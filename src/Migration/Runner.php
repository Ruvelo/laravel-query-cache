<?php

declare(strict_types=1);

namespace Ruvelo\QueryCache\Migration;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Terminal;

/**
 * Shows the plan, asks, and writes it, for `php artisan query-cache:migrate`.
 *
 * @internal
 */
final class Runner
{
    private const SECTIONS = [
        Finding::MANUAL => 'Change by hand',
        Finding::BEHAVIOUR => 'Behaviour that changed on purpose: worth a look',
    ];

    public function __construct(private readonly QueryCacheMigrator $migrator) {}

    public function run(InputInterface $input, SymfonyStyle $io, bool $dryRun = false, bool $force = false): int
    {
        $plan = $this->migrator->plan();

        if ($plan->isEmpty()) {
            $io->newLine();
            $io->writeln('  Nothing here mentions rennokki/laravel-eloquent-query-cache: nothing to do.');
            $io->newLine();

            return 0;
        }

        $width = min((new Terminal)->getWidth(), 120);

        if ($plan->changes !== []) {
            $io->newLine();
            $io->writeln('  <options=bold>'.($dryRun ? 'Would rewrite' : 'To rewrite').'</>');

            foreach ($plan->changes as $change) {
                $io->writeln(self::twoColumns($change->path, $change->summary(), $width));
            }
        }

        foreach (self::SECTIONS as $kind => $title) {
            $findings = $plan->findings($kind);

            if ($findings === []) {
                continue;
            }

            $io->newLine();
            $io->writeln("  <options=bold>{$title}</>");

            foreach ($findings as $finding) {
                $io->writeln('  <fg=yellow>'.$finding->location().'</>');
                $io->writeln('    '.$finding->message);
            }
        }

        $io->newLine();

        if ($plan->changes === []) {
            $io->writeln('  No class names left to rewrite.');
            $io->newLine();

            return 0;
        }

        $files = count($plan->changes).' '.(count($plan->changes) === 1 ? 'file' : 'files');

        if ($dryRun) {
            $io->writeln("  Dry run: nothing written. Run it again without --dry-run to rewrite {$files}.");
            $io->newLine();

            return 0;
        }

        if (! $force) {
            $asked = $input->isInteractive();
            $confirmed = $asked && $io->confirm("Rewrite {$files}?", true);

            // Without a terminal, Symfony takes the question's default as the
            // answer, then turns the input non-interactive: that's no one
            // saying yes, so write nothing, and fail where CI will see it.
            if (! $input->isInteractive()) {
                if ($asked) {
                    $io->newLine(); // off the prompt's line
                }

                $io->writeln("  Nothing written: no one answered (no terminal, or --no-interaction). Run it again with --force to rewrite {$files}.");
                $io->newLine();

                return 1;
            }

            if (! $confirmed) {
                $io->writeln('  Nothing written.');
                $io->newLine();

                return 0;
            }
        }

        $this->migrator->apply($plan);

        $io->writeln("  <fg=green;options=bold>Rewrote {$files}.</> Next: run your tests.");
        $io->newLine();

        return 0;
    }

    private static function twoColumns(string $left, string $right, int $width): string
    {
        $dots = max(3, $width - mb_strlen($left) - mb_strlen($right) - 6);

        return "  {$left} <fg=gray>".str_repeat('.', $dots)."</> {$right}";
    }
}
