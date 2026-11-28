<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\Filter\FilterRegistry;
use Padam87\ImageFilterBundle\Hint\Hints;
use Padam87\ImageFilterBundle\Message\FilterImageMessageAsync;
use Padam87\ImageFilterBundle\Preloader\ImagickReader;
use Padam87\ImageFilterBundle\Preloader\PreloaderChain;
use Padam87\ImageFilterBundle\Preloader\Probe;
use Padam87\ImageFilterBundle\Preset\Preset;
use Padam87\ImageFilterBundle\Preset\PresetRegistry;
use Padam87\ImageFilterBundle\Url\ResolveToken;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\MimeTypes;

/**
 * Turns a page of a source file (an image, a PDF, an SVG, a video...) into a preset's file under the media directory.
 *
 * The files are generated on upload (queue()) and served by the web server as static files. A url of a file not
 * generated yet carries a resolve key, and lands on the MediaController, which generates it on the spot.
 *
 * Paths: <public_dir>/<media_dir>/<preset>[/v<version>]/<source path relative to project_dir, without its
 * extension>_<page>.<format>
 */
class ImageFilter
{
    /** Formats without an alpha channel: flattened onto the background */
    private const array OPAQUE_FORMATS = ['jpg', 'jpeg', 'bmp'];

    /** @var array<string, Hints> */
    private array $hints = [];

    private readonly string $projectDir;
    private readonly string $publicDir;
    private readonly string $mediaDir;

    public function __construct(
        private readonly PresetRegistry $presets,
        private readonly PreloaderChain $preloaders,
        private readonly ImagickReader $reader,
        private readonly FilterRegistry $filters,
        private readonly ResolveToken $token,
        private readonly ?MessageBusInterface $bus,
        string $projectDir,
        string $publicDir,
        string $mediaDir = 'media',
        private readonly string $fallbackBaseUrl = '',
        private readonly string $fallbackSecret = '',
    ) {
        $this->projectDir = rtrim($projectDir, '/\\');
        $this->publicDir = rtrim($publicDir, '/\\');
        $this->mediaDir = trim($mediaDir, '/\\');
    }

    /**
     * Generates the preset's file of the page, unless it is there already
     *
     * @return bool the file is there; false: the source is missing
     *
     * @throws ImageFilterException the source can't be turned into the preset (broken, or no such page)
     */
    public function apply(File|string $source, int $page = 1, string $preset = 'original'): bool
    {
        $preset = $this->presets->get($preset);
        $path = $this->path($source);

        if (!is_file($path) || !is_readable($path)) {
            return false;
        }

        $mimeType = $this->mimeType($path);
        $target = $this->target($path, $page, $preset, $mimeType);

        if (is_file($target)) {
            return true;
        }

        $this->directory(dirname($target));

        // written next to it and renamed: the web server never serves a half-written file, and of two workers
        // generating the same file at once, the last one simply wins
        $temporary = dirname($target) . DIRECTORY_SEPARATOR . '.' . basename($target) . '.' . bin2hex(random_bytes(4)) . '.tmp';

        try {
            if ($preset->passesThrough($mimeType)) {
                if (!@symlink($path, $temporary)) {
                    throw new ImageFilterException(sprintf('Could not link "%s".', $path));
                }
            } else {
                $image = $this->render($path, $page, $preset, $mimeType);

                try {
                    $image->writeImage($this->format($target) . ':' . $temporary);
                } catch (\ImagickException $e) {
                    throw new ImageFilterException(sprintf('Could not write "%s": %s', $target, $e->getMessage()), previous: $e);
                } finally {
                    $image->clear();
                }
            }

            if (!@rename($temporary, $target)) {
                throw new ImageFilterException(sprintf('Could not move the file to "%s".', $target));
            }
        } finally {
            if (is_file($temporary) || is_link($temporary)) {
                @unlink($temporary);
            }
        }

        return true;
    }

    /**
     * The page read and filtered, ready to be written
     *
     * @throws ImageFilterException
     */
    public function render(File|string $source, int $page = 1, Preset|string $preset = 'original', ?string $mimeType = null): \Imagick
    {
        $preset = $preset instanceof Preset ? $preset : $this->presets->get($preset);
        $path = $this->path($source);

        $image = new \Imagick();
        // for the vector sources Imagick reads itself; the preloaders render at their own resolution
        $image->setResolution($preset->resolution, $preset->resolution);
        $image->setBackgroundColor($preset->background);

        $mimeType ??= $this->mimeType($path);
        $hints = $this->hints($preset);

        // a preloader's PNG of the page, or the source itself
        $png = $this->preloaders->preload($path, $page, $mimeType, $hints);

        try {
            if (null === $png) {
                $this->reader->read($image, $path, $page, $mimeType, $hints);
            } else {
                $this->reader->read($image, $png, 1, 'image/png');
            }
        } finally {
            if (null !== $png) {
                @unlink($png);
            }
        }

        try {
            $image->setIteratorIndex(0);
            $this->normalize($image);

            foreach ($preset->filters as $name => $options) {
                $this->filters->get($name)->apply($image, $options, $preset);
            }

            $format = strtolower($preset->format);

            if (in_array($format, self::OPAQUE_FORMATS, true)) {
                $image->setImageBackgroundColor('transparent' === $preset->background ? 'white' : $preset->background);
                $image->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
            }

            if ($preset->strip) {
                $image->stripImage();
            }

            $image->setImageFormat($format);
            $image->setImageCompressionQuality($preset->quality);
        } catch (\ImagickException $e) {
            $image->clear();

            throw new ImageFilterException(sprintf('Page %d of "%s": %s', $page, $path, $e->getMessage()), previous: $e);
        }

        return $image;
    }

    /**
     * Every hint the preset's filters yield, in their order
     */
    public function hints(Preset|string $preset): Hints
    {
        $preset = $preset instanceof Preset ? $preset : $this->presets->get($preset);

        if (isset($this->hints[$preset->name])) {
            return $this->hints[$preset->name];
        }

        $hints = new Hints((function () use ($preset): \Generator {
            foreach ($preset->filters as $name => $options) {
                yield from $this->filters->get($name)->hints($options);
            }
        })());

        return $this->hints[$preset->name] = $hints;
    }

    /**
     * Where the preset's file of the page is (or will be)
     *
     * @param string|null $mimeType the source's, when the source itself is missing (a passthrough preset keeps the
     *                              source's format, so its path depends on it)
     */
    public function getFilteredFile(File|string $source, int $page = 1, string $preset = 'original', ?string $mimeType = null): File
    {
        $path = $this->path($source);

        return new File($this->target($path, $page, $this->presets->get($preset), $mimeType ?? $this->mimeType($path)), false);
    }

    /**
     * The url of the preset's file of the page: the static file, with a resolve key while it is not generated yet.
     * A missing source points to the fallback host, when there is one.
     */
    public function getPublicUrl(File|string|null $source, int $page = 1, string $preset = 'original'): ?string
    {
        if (null === $source) {
            return null;
        }

        $path = $this->path($source);

        if (!is_file($path) && null !== $fallback = $this->getFallbackUrl($source, $page, $preset)) {
            return $fallback;
        }

        $target = $this->getFilteredFile($path, $page, $preset)->getPathname();
        $url = $this->publicPath($target) . '?t=' . (is_file($path) ? filemtime($path) : 0);

        // a source outside the project has no path the MediaController could find it by: generate it with apply()
        if (!is_file($target) && !$this->isExternal($path)) {
            $url .= '&resolve=' . $this->token->encode($this->mediaPath($target));
        }

        return $url;
    }

    /**
     * The same file on another host (fallback.base_url): in dev, with a copy of the prod database, the uploaded
     * files are missing locally. With fallback.secret (the other host's secret), it generates what it has not yet.
     */
    public function getFallbackUrl(File|string $source, int $page = 1, string $preset = 'original', ?string $mimeType = null): ?string
    {
        if ('' === $this->fallbackBaseUrl) {
            return null;
        }

        $path = $this->path($source);
        $target = $this->getFilteredFile($path, $page, $preset, $mimeType)->getPathname();
        $url = rtrim($this->fallbackBaseUrl, '/') . $this->publicPath($target);

        if ('' !== $this->fallbackSecret && !$this->isExternal($path)) {
            $url .= '?resolve=' . $this->token->encode($this->mediaPath($target), $this->fallbackSecret);
        }

        return $url;
    }

    /**
     * Deletes the generated files of every page of the source, of the given presets (all by default)
     *
     * @param list<string>|null $presets
     */
    public function clearCache(File|string $source, ?array $presets = null): void
    {
        $path = $this->path($source);
        $base = $this->relativePath($path);

        foreach ($presets ?? array_keys($this->presets->all()) as $name) {
            $directory = $this->mediaRoot() . DIRECTORY_SEPARATOR . $this->presets->get($name)->directory();

            foreach (glob($directory . DIRECTORY_SEPARATOR . $base . '_*.*', GLOB_NOSORT) ?: [] as $file) {
                // <base>_<page>.<format>, not another source whose name starts the same
                if (preg_match('~^_\d+\.[^.' . preg_quote(DIRECTORY_SEPARATOR, '~') . ']+$~', substr($file, strlen($directory . DIRECTORY_SEPARATOR . $base)))) {
                    @unlink($file);
                }
            }
        }
    }

    /**
     * Queues the generation of every page of the source, in the given presets (the auto ones by default)
     *
     * @param list<string>|null $presets
     *
     * @return int the messages dispatched
     */
    public function queue(File|string $source, ?array $presets = null, ?int $pageCount = null): int
    {
        if (null === $this->bus) {
            throw new \LogicException('Queueing needs symfony/messenger with a default bus.');
        }

        $path = $this->path($source);
        $pageCount ??= $this->probe($path)?->pageCount ?? 1;
        $presets ??= array_map(fn (Preset $preset) => $preset->name, $this->presets->auto());
        $count = 0;

        foreach ($presets as $preset) {
            $this->presets->get($preset);

            for ($page = 1; $page <= $pageCount; ++$page) {
                $this->bus->dispatch(new FilterImageMessageAsync($path, $page, $preset));
                ++$count;
            }
        }

        return $count;
    }

    /**
     * The page count and the first page's size of the source: null when nothing can read it
     */
    public function probe(File|string $source): ?Probe
    {
        $path = $this->path($source);

        if (!is_file($path)) {
            return null;
        }

        return $this->preloaders->probe($path, $this->mimeType($path)) ?? $this->reader->probe($path);
    }

    /**
     * The source, the page and the preset of a requested file, found from its path under the media directory:
     * <preset>[/v<version>]/<source path without its extension>_<page>.<format>. The source is the file of that name
     * (with any extension) whose preset file is exactly this one.
     *
     * @param string $mediaPath the requested file's path under the media directory
     * @param string $token     its resolve key
     *
     * @return array{string, int, string}|null null for a key not signed here, an unknown preset or version, a source
     *                                         that is gone
     */
    public function resolve(string $mediaPath, string $token): ?array
    {
        $mediaPath = ltrim(str_replace('\\', '/', $mediaPath), '/');

        if (str_contains('/' . $mediaPath . '/', '/../') || !$this->token->verify($mediaPath, $token)) {
            return null;
        }

        $segments = explode('/', $mediaPath);
        $name = array_shift($segments);

        if (!$this->presets->has($name)) {
            return null;
        }

        $preset = $this->presets->get($name);

        if (null !== $preset->version && array_shift($segments) !== 'v' . $preset->version) {
            return null;
        }

        if (!preg_match('~^(.+)_(\d+)\.[A-Za-z0-9]+$~', implode('/', $segments), $m) || str_starts_with($m[1], '_external/')) {
            return null;
        }

        [$relative, $page] = [$m[1], (int) $m[2]];
        $expected = $this->mediaRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $mediaPath);

        foreach ($this->sources($this->projectDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative)) as $source) {
            if ($this->target($source, $page, $preset, $this->mimeType($source)) === $expected) {
                return [$source, $page, $name];
            }
        }

        return null;
    }

    public function projectDir(): string
    {
        return $this->projectDir;
    }

    public function mediaRoot(): string
    {
        return $this->publicDir . DIRECTORY_SEPARATOR . $this->mediaDir;
    }

    /**
     * The source path relative to the project, without its extension: the generated files' names
     */
    public function relativePath(string $path): string
    {
        $prefix = $this->projectDir . DIRECTORY_SEPARATOR;

        if (str_starts_with($path, $prefix)) {
            $relative = substr($path, strlen($prefix));
        } else {
            // outside the project (a temporary file): no directories of the server in the media directory
            $relative = '_external' . DIRECTORY_SEPARATOR . sha1($path) . DIRECTORY_SEPARATOR . basename($path);
        }

        $extension = pathinfo($relative, PATHINFO_EXTENSION);

        return '' === $extension ? $relative : substr($relative, 0, -strlen($extension) - 1);
    }

    private function target(string $path, int $page, Preset $preset, string $mimeType): string
    {
        $format = $preset->passesThrough($mimeType) ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : $preset->format;

        return implode(DIRECTORY_SEPARATOR, [
            $this->mediaRoot(),
            $preset->directory(),
            $this->relativePath($path) . '_' . $page . '.' . $format,
        ]);
    }

    /**
     * The files a source path without its extension can be: the path itself, or with any one extension
     *
     * @return list<string>
     */
    private function sources(string $base): array
    {
        $sources = is_file($base) ? [$base] : [];

        foreach (glob(addcslashes($base, '*?[]\\') . '.*', GLOB_NOSORT) ?: [] as $file) {
            if (is_file($file) && !str_contains(substr($file, strlen($base) + 1), '.')) {
                $sources[] = $file;
            }
        }

        // two sources of the same name have the same preset files (the extension is not in their path): the image
        // one first, then by name
        usort($sources, fn (string $a, string $b) => [!str_starts_with($this->mimeType($a), 'image/'), $a] <=> [!str_starts_with($this->mimeType($b), 'image/'), $b]);

        return $sources;
    }

    /**
     * The file's path under the media directory, with forward slashes: what a resolve key signs
     */
    private function mediaPath(string $target): string
    {
        return str_replace(DIRECTORY_SEPARATOR, '/', substr($target, strlen($this->mediaRoot()) + 1));
    }

    private function isExternal(string $path): bool
    {
        return !str_starts_with($path, $this->projectDir . DIRECTORY_SEPARATOR);
    }

    private function publicPath(string $target): string
    {
        return str_replace(DIRECTORY_SEPARATOR, '/', substr($target, strlen($this->publicDir)));
    }

    private function path(File|string $source): string
    {
        $path = $source instanceof File ? $source->getPathname() : $source;

        if (!str_starts_with($path, '/') && !preg_match('~^[a-zA-Z]:[/\\\\]~', $path)) {
            $path = $this->projectDir . DIRECTORY_SEPARATOR . $path;
        }

        return $path;
    }

    private function mimeType(string $path): string
    {
        $mimeTypes = MimeTypes::getDefault();

        if (is_file($path) && null !== $mimeType = $mimeTypes->guessMimeType($path)) {
            // fileinfo calls SVGs without an XML declaration plain text
            if (in_array($mimeType, ['text/plain', 'text/xml', 'application/xml'], true) && 'svg' === strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
                return 'image/svg+xml';
            }

            return $mimeType;
        }

        return $mimeTypes->getMimeTypes(strtolower(pathinfo($path, PATHINFO_EXTENSION)))[0] ?? 'application/octet-stream';
    }

    /**
     * Turned upright by the EXIF orientation, in sRGB
     */
    private function normalize(\Imagick $image): void
    {
        if (method_exists($image, 'autoOrient')) {
            $image->autoOrient();
        } elseif (\Imagick::ORIENTATION_UNDEFINED !== $image->getImageOrientation()) {
            match ($image->getImageOrientation()) {
                \Imagick::ORIENTATION_BOTTOMRIGHT => $image->rotateImage('none', 180),
                \Imagick::ORIENTATION_RIGHTTOP => $image->rotateImage('none', 90),
                \Imagick::ORIENTATION_LEFTBOTTOM => $image->rotateImage('none', -90),
                default => null,
            };

            $image->setImageOrientation(\Imagick::ORIENTATION_TOPLEFT);
        }

        if (\Imagick::COLORSPACE_CMYK === $image->getImageColorspace()) {
            $image->transformImageColorspace(\Imagick::COLORSPACE_SRGB);
        }
    }

    private function format(string $target): string
    {
        return strtolower(pathinfo($target, PATHINFO_EXTENSION));
    }

    private function directory(string $directory): void
    {
        if (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
            throw new ImageFilterException(sprintf('Could not create "%s".', $directory));
        }
    }
}
