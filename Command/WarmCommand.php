<?php

declare(strict_types=1);

namespace Padam87\ImageFilterBundle\Command;

use Padam87\ImageFilterBundle\Exception\ImageFilterException;
use Padam87\ImageFilterBundle\ImageFilter;
use Padam87\ImageFilterBundle\Preset\Preset;
use Padam87\ImageFilterBundle\Preset\PresetRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Finder\Finder;

/**
 * After a new preset or a new version of one, or on an empty media directory: queues (or generates) the files of
 * every source under the given paths
 */
#[AsCommand(name: 'image-filter:warm', description: 'Queues the generation of the presets\' files of the sources under the paths')]
final class WarmCommand extends Command
{
    public function __construct(
        private ImageFilter $imageFilter,
        private PresetRegistry $presets,
        private string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('paths', InputArgument::IS_ARRAY | InputArgument::REQUIRED, 'Files or directories, relative to the project (e.g. public/uploads)')
            ->addOption('preset', 'p', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'The presets (default: the auto ones)')
            ->addOption('sync', null, InputOption::VALUE_NONE, 'Generate them now instead of queueing');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $presets = $input->getOption('preset') ?: array_map(fn (Preset $preset) => $preset->name, $this->presets->auto());

        if ([] === $presets) {
            $io->error('No auto presets: name them with --preset.');

            return Command::INVALID;
        }

        foreach ($presets as $preset) {
            if (!$this->presets->has($preset)) {
                $io->error(sprintf('Unknown preset "%s".', $preset));

                return Command::INVALID;
            }
        }

        $sync = $input->getOption('sync');
        $sources = $skipped = $files = $failed = 0;

        foreach ($this->sources($input->getArgument('paths')) as $path) {
            $probe = $this->imageFilter->probe($path);

            if (null === $probe) {
                ++$skipped;
                $io->writeln(sprintf('Skipped (unreadable): %s', $path), OutputInterface::VERBOSITY_VERBOSE);

                continue;
            }

            ++$sources;

            if (!$sync) {
                $files += $this->imageFilter->queue($path, $presets, $probe->pageCount);

                continue;
            }

            foreach ($presets as $preset) {
                for ($page = 1; $page <= $probe->pageCount; ++$page) {
                    try {
                        $this->imageFilter->apply($path, $page, $preset);
                        ++$files;
                    } catch (ImageFilterException $e) {
                        ++$failed;
                        $io->warning($e->getMessage());
                    }
                }
            }
        }

        $io->success(sprintf(
            '%d sources, %d files %s%s%s.',
            $sources,
            $files,
            $sync ? 'generated' : 'queued',
            $failed > 0 ? sprintf(', %d failed', $failed) : '',
            $skipped > 0 ? sprintf(', %d unreadable sources skipped', $skipped) : '',
        ));

        return $failed > 0 ? Command::FAILURE : Command::SUCCESS;
    }

    /**
     * @param list<string> $paths
     *
     * @return iterable<string>
     */
    private function sources(array $paths): iterable
    {
        foreach ($paths as $path) {
            $path = str_starts_with($path, '/') ? $path : $this->projectDir . '/' . $path;

            if (is_file($path)) {
                yield $path;
            } elseif (is_dir($path)) {
                foreach (Finder::create()->files()->in($path)->ignoreDotFiles(true)->sortByName() as $file) {
                    yield $file->getPathname();
                }
            }
        }
    }
}
