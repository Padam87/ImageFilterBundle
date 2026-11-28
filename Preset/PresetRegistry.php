<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Preset;

use Padam87\ImageFilterBundle\Exception\UnknownPresetException;

final class PresetRegistry
{
    /** @var array<string, Preset> */
    private array $presets = [];

    /**
     * @param array<string, array<string, mixed>> $config the presets of the bundle configuration
     */
    public function __construct(array $config = [])
    {
        foreach ($config as $name => $preset) {
            $this->add(new Preset(
                name: $name,
                format: $preset['format'] ?? 'webp',
                quality: $preset['quality'] ?? 80,
                background: $preset['background'] ?? 'transparent',
                version: isset($preset['version']) ? (string) $preset['version'] : null,
                passthrough: $preset['passthrough'] ?? false,
                auto: $preset['auto'] ?? false,
                strip: $preset['strip'] ?? true,
                resolution: $preset['resolution'] ?? 144,
                filters: array_map(fn (mixed $options) => (array) $options, $preset['filters'] ?? []),
            ));
        }
    }

    public function add(Preset $preset): void
    {
        $this->presets[$preset->name] = $preset;
    }

    public function has(string $name): bool
    {
        return isset($this->presets[$name]);
    }

    /**
     * @throws UnknownPresetException
     */
    public function get(string $name): Preset
    {
        return $this->presets[$name] ?? throw new UnknownPresetException(sprintf('Unknown image filter preset "%s".', $name));
    }

    /**
     * @return array<string, Preset>
     */
    public function all(): array
    {
        return $this->presets;
    }

    /**
     * The presets generated on upload (ImageFilter::queue() without presets)
     *
     * @return list<Preset>
     */
    public function auto(): array
    {
        return array_values(array_filter($this->presets, fn (Preset $preset) => $preset->auto));
    }
}
