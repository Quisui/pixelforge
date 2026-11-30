<?php

namespace App\Console\Commands;

use App\Reviewer\ExampleRuns;
use App\Reviewer\ReviewerAccount;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Symfony\Component\Console\Output\OutputInterface;

final class CreateReviewer extends Command
{
    protected $signature = 'reviewer:create {--email=} {--reset-password} {--force} {--examples} {--timeout=300}';

    protected $description = 'Create or update the funded reviewer admin account';

    public function handle(ReviewerAccount $account, ExampleRuns $examples): int
    {
        $timeout = filter_var($this->option('timeout'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($timeout === false) {
            $this->error('The timeout must be a non-negative whole number of seconds.');

            return self::FAILURE;
        }
        try {
            [$user, $password] = $account->ensure(
                $this->option('email') ?? config('reviewer.email') ?? '',
                config('reviewer.password'), (bool) $this->option('reset-password'), (bool) $this->option('force'),
            );
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
        $this->info('Reviewer ready: '.$user->email);
        if ($password !== null) {
            $this->output->writeln('Password: '.$password, OutputInterface::OUTPUT_RAW);
        }

        if ($this->option('examples')) {
            $result = $examples->submit($user, $timeout);
            $this->table(['Keyword', 'Status', 'UUID'], $result['rows']);
            if ($result['missing'] !== []) {
                $this->error($result['reason'].' Not submitted: '.implode(', ', $result['missing']));

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }
}
