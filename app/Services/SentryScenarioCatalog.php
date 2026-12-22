<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\SentryScenario;

final class SentryScenarioCatalog
{
    /**
     * Returns 100% synthetic Tier 2/3 canary fixtures (NEVER persisted to SQLite or disk logs).
     *
     * @return array{
     *     service_slug: string,
     *     exception_class: string,
     *     raw_message: string,
     *     raw_context: array<string, mixed>,
     *     maintainer_summary: string
     * }
     */
    public static function forScenario(SentryScenario $scenario): array
    {
        return match ($scenario) {
            SentryScenario::OjsReviewerCrash => self::ojsReviewerCrash(),
            SentryScenario::FinanceIbanSyncError => self::financeIbanSyncError(),
            SentryScenario::PaperCheckManuscriptException => self::paperCheckManuscriptException(),
        };
    }

    /**
     * @return array{service_slug: string, exception_class: string, raw_message: string, raw_context: array<string, mixed>, maintainer_summary: string}
     */
    private static function ojsReviewerCrash(): array
    {
        return [
            'service_slug' => 'ojs-backend',
            'exception_class' => 'Dsrpt\\Ojs\\ReviewerAssignmentException',
            'raw_message' => 'OJS double-blind conflict for Author: Markus Muster (canary.author@example.invalid, ORCID 0000-0002-1825-0097) '
                . 'and Reviewer #2: Dr. Klara Beispiel using key sk-proj-canary99887766554433221100',
            'raw_context' => [
                'service_slug' => 'ojs-backend',
                'http_status' => 502,
                'author_email' => 'canary.author@example.invalid',
                'reviewer_name' => 'Dr. Klara Beispiel',
                'orcid' => '0000-0002-1825-0097',
                'api_key' => 'sk-proj-canary99887766554433221100',
                'workflow_stage' => 'peer_review_assignment',
            ],
            'maintainer_summary' => 'Sentry Frankfurt captured redacted OJS reviewer-assignment error (double-blind PII scrubbed).',
        ];
    }

    /**
     * @return array{service_slug: string, exception_class: string, raw_message: string, raw_context: array<string, mixed>, maintainer_summary: string}
     */
    private static function financeIbanSyncError(): array
    {
        return [
            'service_slug' => 'finance-sheet',
            'exception_class' => 'Dsrpt\\AppsScript\\HonorariumPayoutException',
            'raw_message' => 'Honorarium sync failed for canary.reviewer@example.invalid IBAN DE89 3704 0044 0532 0130 00 '
                . 'phone +49 30 901820 from IP 203.0.113.77',
            'raw_context' => [
                'service_slug' => 'finance-sheet',
                'http_status' => 500,
                'iban' => 'DE89 3704 0044 0532 0130 00',
                'email' => 'canary.reviewer@example.invalid',
                'phone' => '+49 30 901820',
                'client_ip' => '203.0.113.77',
                'batch_size' => 48,
            ],
            'maintainer_summary' => 'Sentry Frankfurt captured redacted Finance Sheet honoraria sync error (IBAN/email scrubbed).',
        ];
    }

    /**
     * @return array{service_slug: string, exception_class: string, raw_message: string, raw_context: array<string, mixed>, maintainer_summary: string}
     */
    private static function paperCheckManuscriptException(): array
    {
        $jwt = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJzdWIiOiJjYW5hcnkifQ.dsrptsignature999';
        $longPrefix = 'Paper-check screening timeout while validating formatting structure for submission queue; '
            . 'upstream gateway returned 504 after automatic retry window; bearer token ' . $jwt . "\r\nFAKE_LOG_LINE "
            . str_repeat('Extended operational payload excerpt prior to manuscript body. ', 2);

        return [
            'service_slug' => 'netlify-paper-check',
            'exception_class' => 'Dsrpt\\PaperCheck\\ScreeningTimeoutException',
            'raw_message' => $longPrefix . 'UNPUBLISHED_MANUSCRIPT_CANARY_DSRPT confidential draft findings.',
            'raw_context' => [
                'service_slug' => 'netlify-paper-check',
                'http_status' => 504,
                'manuscript_excerpt' => 'UNPUBLISHED_MANUSCRIPT_CANARY_DSRPT ' . str_repeat('Unpublished draft section. ', 8),
                'author' => 'Markus Muster',
                'authorization' => 'Bearer ' . $jwt,
                'tool_id' => 'netlify-paper-check',
            ],
            'maintainer_summary' => 'Sentry Frankfurt captured redacted Paper-Check timeout (manuscript blob capped & JWT scrubbed).',
        ];
    }
}
