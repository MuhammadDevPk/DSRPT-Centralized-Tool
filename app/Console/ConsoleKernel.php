<?php

declare(strict_types=1);

namespace App\Console;

use App\Console\Commands\CommandInterface;
use App\Console\Commands\MigrateCommand;
use App\Console\Commands\PrivacyPruneCommand;
use App\Console\Commands\ResetCommand;
use App\Console\Commands\SeedCommand;
use App\Console\Commands\VerifyRulesCommand;
use App\Console\Rules\BudgetRuleChecker;
use App\Console\Rules\SecurityViewRuleChecker;
use App\Console\Rules\SyntaxRuleChecker;
use App\Exceptions\AppException;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteAiGatewayRepository;
use App\Repositories\Sqlite\SqliteAlertRepository;
use App\Repositories\Sqlite\SqliteConnection;
use App\Repositories\Sqlite\SqliteIncidentRepository;
use App\Repositories\Sqlite\SqliteSentryEventRepository;
use App\Repositories\Sqlite\SqliteServiceRepository;
use App\Security\CanaryAuditScanner;
use App\Security\RetentionPruner;
use App\Services\ControlRoomRepositories;
use App\Services\DashboardService;
use App\Services\DemoWorkspaceGuard;
use App\Services\SimulationResetService;
use App\Support\Clock;
use App\Support\Config;
use Database\Seeders\DsrptBaselineSeeder;
use Throwable;

final class ConsoleKernel
{
    /** @var array<string, CommandInterface> */
    private array $commands = [];

    /**
     * @param list<CommandInterface> $commands
     */
    public function __construct(array $commands)
    {
        foreach ($commands as $command) {
            $this->commands[$command->name()] = $command;
        }
    }

    public static function boot(string $rootPath): self
    {
        $config = Config::fromDirectory($rootPath . '/config');
        $clock = new Clock(null, $config->string('app.timezone', 'Europe/Berlin'));
        $connection = new SqliteConnection($config->string('app.paths.db_path'));
        $runner = new MigrationRunner($connection, $clock, $config->string('app.paths.migrations_path'));
        $seeder = new DsrptBaselineSeeder($connection, $config, $clock);
        $pruner = new RetentionPruner($connection, $config, $clock);

        $scanner = new CanaryAuditScanner($connection, $clock, $config->string('app.paths.log_path'));

        return new self([
            new MigrateCommand($runner),
            new SeedCommand($seeder),
            self::buildResetCommand($connection, $config, $clock),
            new PrivacyPruneCommand($pruner),
            new VerifyRulesCommand(
                new SyntaxRuleChecker(),
                new BudgetRuleChecker(),
                new SecurityViewRuleChecker(),
                $scanner,
                $rootPath,
            ),
        ]);
    }

    /**
     * @param list<string> $argv
     */
    public function run(array $argv): int
    {
        $name = $argv[1] ?? null;
        if ($name === null || in_array($name, ['list', 'help', '-h', '--help'], true)) {
            $this->renderHelp();
            return 0;
        }

        $command = $this->commands[$name] ?? null;
        if ($command === null) {
            fwrite(STDERR, sprintf("Unknown command \"%s\". Run \"php bin/console list\" for available commands.\n", $name));
            return 1;
        }

        /** @var list<string> $args */
        $args = array_values(array_slice($argv, 2));

        return $this->dispatch($command, $args);
    }

    private static function buildResetCommand(
        SqliteConnection $connection,
        Config $config,
        Clock $clock,
    ): ResetCommand {
        $seeder = new DsrptBaselineSeeder($connection, $config, $clock);
        $pruner = new RetentionPruner($connection, $config, $clock);
        $repos = new ControlRoomRepositories(
            new SqliteServiceRepository($connection),
            new SqliteIncidentRepository($connection),
            new SqliteAlertRepository($connection),
            new SqliteSentryEventRepository($connection),
            new SqliteAiGatewayRepository($connection),
        );
        $workspace = new DemoWorkspaceGuard($seeder, $pruner);
        $scanner = new CanaryAuditScanner($connection, $clock, $config->string('app.paths.log_path'));
        $dashboard = new DashboardService($repos, $workspace, $scanner, $config, $clock);

        return new ResetCommand(new SimulationResetService($seeder, $pruner, $dashboard));
    }

    /**
     * @param list<string> $args
     */
    private function dispatch(CommandInterface $command, array $args): int
    {
        try {
            return $command->execute($args);
        } catch (AppException $e) {
            fwrite(STDERR, sprintf("[%s] %s\n", $e->errorCode(), $e->publicMessage()));
            return 1;
        } catch (Throwable $e) {
            fwrite(STDERR, sprintf("[CONSOLE_ERROR] %s\n", $e->getMessage()));
            return 1;
        }
    }

    private function renderHelp(): void
    {
        fwrite(STDOUT, "DSRPT Operations Control Room CLI\n\nAvailable commands:\n");
        foreach ($this->commands as $command) {
            fwrite(STDOUT, sprintf("  %-18s %s\n", $command->name(), $command->description()));
        }
    }
}
