<?php

declare(strict_types=1);

namespace App\Enums;

enum SentryScenario: string
{
    case OjsReviewerCrash = 'ojs_reviewer_crash';
    case FinanceIbanSyncError = 'finance_iban_sync_error';
    case PaperCheckManuscriptException = 'paper_check_manuscript_exception';

    public function label(): string
    {
        return match ($this) {
            self::OjsReviewerCrash => 'OJS Double-Blind Reviewer Assignment Crash',
            self::FinanceIbanSyncError => 'Finance Sheet Honoraria IBAN Sync Error',
            self::PaperCheckManuscriptException => 'Netlify Paper-Check Manuscript Timeout',
        };
    }

    public function serviceSlug(): string
    {
        return match ($this) {
            self::OjsReviewerCrash => 'ojs-backend',
            self::FinanceIbanSyncError => 'finance-sheet',
            self::PaperCheckManuscriptException => 'netlify-paper-check',
        };
    }
}
