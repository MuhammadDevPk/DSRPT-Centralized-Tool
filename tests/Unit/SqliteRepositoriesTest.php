<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DTOs\AiGatewayLogRecord;
use App\DTOs\AiGatewayState;
use App\DTOs\AlertRecord;
use App\DTOs\IncidentRecord;
use App\DTOs\SentryEventRecord;
use App\DTOs\ServiceHeartbeatUpdate;
use App\Enums\AiGatewayLogStatus;
use App\Enums\AlertChannel;
use App\Enums\DataTier;
use App\Enums\IncidentSeverity;
use App\Enums\IncidentStatus;
use App\Enums\ServiceStatus;
use App\Exceptions\DomainRuleException;
use App\Exceptions\NotFoundException;
use App\Repositories\Sqlite\MigrationRunner;
use App\Repositories\Sqlite\SqliteAiGatewayRepository;
use App\Repositories\Sqlite\SqliteAlertRepository;
use App\Repositories\Sqlite\SqliteConnection;
use App\Repositories\Sqlite\SqliteIncidentRepository;
use App\Repositories\Sqlite\SqliteRateLimitRepository;
use App\Repositories\Sqlite\SqliteSentryEventRepository;
use App\Repositories\Sqlite\SqliteServiceRepository;
use App\Support\Clock;
use App\Support\Config;
use Database\Seeders\DsrptBaselineSeeder;
use Tests\TestCase;

final class SqliteRepositoriesTest extends TestCase
{
    private string $tempDbPath = '';

    private ?SqliteConnection $conn = null;

    private ?Clock $clock = null;

    protected function setUp(): void
    {
        $this->tempDbPath = sys_get_temp_dir() . '/dsrpt_p5_' . bin2hex(random_bytes(8)) . '.sqlite';
        $this->conn = new SqliteConnection($this->tempDbPath);
        $this->clock = Clock::fixed(1766323200, 'UTC');

        $root = dirname(__DIR__, 2);
        (new MigrationRunner($this->conn, $this->clock, $root . '/database/migrations'))->migrate();
        $seeder = new DsrptBaselineSeeder($this->conn, Config::fromDirectory($root . '/config'), $this->clock);
        $seeder->seed('session-alpha-01');
        $seeder->seed('session-beta-002');
    }

    protected function tearDown(): void
    {
        foreach ([$this->tempDbPath, $this->tempDbPath . '-wal', $this->tempDbPath . '-shm'] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    public function testServiceRepositoryUpdatesHeartbeatWithinIsolatedSession(): void
    {
        $repo = new SqliteServiceRepository($this->conn());
        $clock = $this->clock();
        $this->assertCount(8, $repo->all('session-alpha-01'));
        $this->assertSame(['healthy' => 8, 'degraded' => 0, 'critical' => 0], $repo->countByStatus('session-alpha-01'));

        $update = new ServiceHeartbeatUpdate(
            ServiceStatus::Critical, 504, 184, 304, 360, $clock->nowUtcIso(),
            'Timed out at 184/304 papers (6m Apps Script limit)', $clock->nowUtcIso(),
        );
        $updated = $repo->updateHeartbeatState('session-alpha-01', 'master-papers-sheet', $update);

        $this->assertSame(ServiceStatus::Critical, $updated->status);
        $this->assertSame(184, $updated->syncProcessedCount);
        $this->assertSame('master-papers-sheet', $repo->updateHeartbeatState('session-alpha-01', 'master-papers-sheet', $update)->slug);
        $this->assertSame(['healthy' => 7, 'degraded' => 0, 'critical' => 1], $repo->countByStatus('session-alpha-01'));
        $this->assertSame(['healthy' => 8, 'degraded' => 0, 'critical' => 0], $repo->countByStatus('session-beta-002'));

        $this->expectException(NotFoundException::class);
        $repo->updateHeartbeatState('session-alpha-01', 'missing-slug', new ServiceHeartbeatUpdate(
            ServiceStatus::Healthy, 200, 1, 1, 1, $clock->nowUtcIso(), 'OK', $clock->nowUtcIso(),
        ));
    }

    public function testIncidentAndAlertRepositoriesEnforceDedupeAndZeroSaraInterruptions(): void
    {
        $incidents = new SqliteIncidentRepository($this->conn());
        $clock = $this->clock();
        $created = $incidents->create('session-alpha-01', new IncidentRecord(
            0, 'INC-P5-001', 'master-papers-sheet', IncidentSeverity::Critical, IncidentStatus::Open,
            'Partial sync timeout', 'Timed out at 184/304', 'Zero staff impact', $clock->nowUtcIso(), null,
        ));
        $incidents->create('session-beta-002', new IncidentRecord(
            0, 'INC-P5-002', 'master-papers-sheet', IncidentSeverity::Critical, IncidentStatus::Open,
            'Isolated beta', 'Must remain open', 'Zero staff impact', $clock->nowUtcIso(), null,
        ));

        $this->assertTrue($created->id > 0);
        $this->assertSame(1, $incidents->countByStatus('session-alpha-01')['open']);
        $this->assertSame(1, $incidents->resolveOpenForService('session-alpha-01', 'master-papers-sheet', $clock->nowUtcIso()));
        $this->assertSame(0, $incidents->countByStatus('session-alpha-01')['open']);
        $this->assertSame(1, $incidents->countByStatus('session-beta-002')['open']);
        $this->assertCount(1, $incidents->recent('session-alpha-01', 0));

        $alerts = new SqliteAlertRepository($this->conn());
        $saved = $alerts->record('session-alpha-01', new AlertRecord(
            0, 'hb-timeout-master', 'master-papers-sheet', IncidentSeverity::Critical,
            AlertChannel::MaintainerPager, 'Maintainer (Malik)', false, 'Timeout 184/304', $clock->nowUtcIso(),
        ));
        $this->assertTrue($saved->id > 0);
        $this->assertTrue($alerts->existsRecentByDedupeKey('session-alpha-01', 'hb-timeout-master', $clock->minusSecondsUtcIso(300)));
        $this->assertSame(0, $alerts->countSaraInterruptions('session-alpha-01'));
        $this->assertTrue($alerts->countSince('session-alpha-01', $clock->minusDaysUtcIso(1)) >= 2);

        $this->expectException(DomainRuleException::class);
        $alerts->record('session-alpha-01', new AlertRecord(
            0, 'bad', 'ojs-backend', IncidentSeverity::Critical,
            AlertChannel::MaintainerPager, 'Sara', true, 'Forbidden', $clock->nowUtcIso(),
        ));
    }

    public function testSentryRepositoryEnforcesTier1ValidJsonAndEuDsnRegion(): void
    {
        $repo = new SqliteSentryEventRepository($this->conn());
        $clock = $this->clock();
        $before = $repo->countTotal('session-alpha-01');
        $saved = $repo->record('session-alpha-01', new SentryEventRecord(
            0, 'evt-eu-p5-1', 'ojs-backend', 'ojs_reviewer_crash', 'de.sentry.io',
            'RuntimeException', 'Scrubbed [REDACTED:EMAIL]', '{"ok":true}', 3, DataTier::Tier1Operational, $clock->nowUtcIso(),
        ));

        $this->assertTrue($saved->id > 0);
        $this->assertSame($before + 1, $repo->countTotal('session-alpha-01'));
        $recent = $repo->recent('session-alpha-01', 1);
        $this->assertCount(1, $recent);
        $this->assertSame('evt-eu-p5-1', $recent[0]->eventId);

        $badJsonBlocked = false;
        try {
            $repo->record('session-alpha-01', new SentryEventRecord(
                0, 'evt-bad-json', 'ojs-backend', 'x', 'de.sentry.io', 'Ex', 'msg', '{invalid', 0, DataTier::Tier1Operational, $clock->nowUtcIso(),
            ));
        } catch (DomainRuleException) {
            $badJsonBlocked = true;
        }
        $this->assertTrue($badJsonBlocked);

        $this->expectException(DomainRuleException::class);
        $repo->record('session-alpha-01', new SentryEventRecord(
            0, 'evt-bad', 'ojs-backend', 'x', 'de.sentry.io', 'Ex', 'msg', '{}', 0, DataTier::Tier2Personal, $clock->nowUtcIso(),
        ));
    }

    public function testAiGatewayAndRateLimitRepositoriesEnforceEuZdrAndAtomicWindows(): void
    {
        $ai = new SqliteAiGatewayRepository($this->conn());
        $clock = $this->clock();
        $state = $ai->getState('session-alpha-01');
        $this->assertSame('eu.api.openai.com', $state->endpointHost);

        $nextState = new AiGatewayState(
            'gpt-4o-mini-eu', 'gpt-4.1-eu', 'gpt-4.1-mini-eu', 'eu.api.openai.com',
            true, true, true, $state->dailyBudgetEurMicros, $state->dailySpentEurMicros + 400, $clock->nowUtcIso(),
        );
        $ai->updateState('session-alpha-01', $nextState);
        $this->assertSame('gpt-4o-mini-eu', $ai->getState('session-alpha-01')->activeModel);
        $this->assertSame('gpt-4.1-mini-eu', $ai->getState('session-beta-002')->activeModel);

        $log = $ai->recordLog('session-alpha-01', new AiGatewayLogRecord(
            0, 'req-eu-p5-1', 'netlify-paper-check', 'gpt-4o-mini-eu', 'gpt-4.1-mini-eu',
            AiGatewayLogStatus::FailoverOk, 200, 390, 820, 262, 2, true, 'EU (eu.api.openai.com)', $clock->nowUtcIso(),
        ));
        $this->assertTrue($log->id > 0);
        $this->assertTrue($ai->countToolRequestsSince('session-alpha-01', 'netlify-paper-check', $clock->minusDaysUtcIso(1)) >= 2);

        $rl = new SqliteRateLimitRepository($this->conn());
        $h1 = $rl->hit('bucket_alpha', 2, 60, 1000);
        $h2 = $rl->hit('bucket_alpha', 2, 60, 1010);
        $h3 = $rl->hit('bucket_alpha', 2, 60, 1020);
        $this->assertTrue($h1['allowed'] && $h2['allowed'] && !$h3['allowed']);
        $this->assertSame(40, $h3['retry_after']);
        $this->assertSame(1, $rl->pruneExpired(1060));

        $this->expectException(DomainRuleException::class);
        $ai->updateState('session-alpha-01', new AiGatewayState(
            'gpt-4o-mini-eu', 'gpt-4.1-eu', null, 'api.openai.com', false, true, false, 5000000, 0, $clock->nowUtcIso(),
        ));
    }

    private function conn(): SqliteConnection
    {
        if ($this->conn === null) {
            $this->fail('Test connection not initialized.');
        }

        return $this->conn;
    }

    private function clock(): Clock
    {
        if ($this->clock === null) {
            $this->fail('Test clock not initialized.');
        }

        return $this->clock;
    }
}
