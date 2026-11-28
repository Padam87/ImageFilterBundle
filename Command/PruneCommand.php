<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Command;

use Padam87\ImageFilterBundle\ImageFilter;
use Padam87\ImageFilterBundle\Preset\PresetRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;

/**
 * Deletes the files of old preset versions, and the files whose source is gone. Only the configured presets'
 * directories are touched: anything else in the media directory (another bundle's cache) is left alone.
 */
#[AsCommand(name: 'image-filter:prune', description: 'Deletes the files of old preset versions and of deleted sources')]
final class PruneCommand extends Command
{
    public function __construct(
        private ImageFilter $imageFilter,
        private PresetRegistry $presets,
        private Filesystem $filesystem = new Filesystem(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List them only')
            ->addOption('keep-orphans', null, InputOption::VALUE_NONE, 'Only the old versions, keep the files of deleted sources');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dryRun = $input->getOption('dry-run');
        $removed = 0;

        foreach ($this->presets->all() as $preset) {
            $root = $this->imageFilter->mediaRoot() . DIRECTORY_SEPARATOR . $preset->name;

            if (!is_dir($root)) {
                continue;
            }

            $current = $this->imageFilter->mediaRoot() . DIRECTORY_SEPARATOR . $preset->directory();

            // a versioned preset: everything beside its current version is an old one (or from before it had one)
            if ($current !== $root) {
                foreach (Finder::create()->in($root)->depth(0) as $entry) {
                    if ($entry->getPathname() === $current) {
                        continue;
                    }

                    $io->writeln(sprintf('Old version: %s', $entry->getPathname()), OutputInterface::VERBOSITY_VERBOSE);
                    $removed += $entry->isDir() ? iterator_count(Finder::create()->files()->in($entry->getPathname())) : 1;

                    if (!$dryRun) {
                        $this->filesystem->remove($entry->getPathname());
                    }
                }
            }

            if ($input->getOption('keep-orphans') || !is_dir($current)) {
                continue;
            }

            foreach (Finder::create()->files()->in($current)->exclude('_external')->ignoreDotFiles(false) as $file) {
                // a temporary file of a generation that died
                $orphan = str_ends_with($file->getFilename(), '.tmp') && $file->getMTime() < time() - 3600;

                if (!$orphan && !str_ends_with($file->getFilename(), '.tmp')) {
                    $orphan = !$this->hasSource($file->getRelativePathname());
                }

                if (!$orphan) {
                    continue;
                }

                $io->writeln(sprintf('Orphan: %s', $file->getPathname()), OutputInterface::VERBOSITY_VERBOSE);
                ++$removed;

                if (!$dryRun) {
                    $this->filesystem->remove($file->getPathname());
                }
            }
        }

        $io->success(sprintf('%d files %s.', $removed, $dryRun ? 'to delete' : 'deleted'));

        return Command::SUCCESS;
    }

    /**
     * <source relative path without its extension>_<page>.<format>: is there a file of that name, with any extension?
     */
    private function hasSource(string $relativePathname): bool
    {
        if (!preg_match('~^(.+)_\d+\.[^.]+$~', $relativePathname, $m)) {
            return true;
        }

        $base = $this->projectDirOf() . DIRECTORY_SEPARATOR . $m[1];

        if (is_file($base)) {
            return true;
        }

        foreach (glob(addcslashes($base, '*?[]') . '.*', GLOB_NOSORT) ?: [] as $candidate) {
            if (is_file($candidate) && !str_contains(substr($candidate, strlen($base) + 1), DIRECTORY_SEPARATOR)) {
                return true;
            }
        }

        return false;
    }

    private function projectDirOf(): string
    {
        return $this->imageFilter->projectDir();
    }
}
