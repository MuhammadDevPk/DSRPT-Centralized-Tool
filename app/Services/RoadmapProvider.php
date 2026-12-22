<?php

declare(strict_types=1);

namespace App\Services;

use App\DTOs\DataTierDto;
use App\DTOs\RoadmapPhaseDto;
use App\Enums\DataTier;

final class RoadmapProvider
{
    /**
     * @return list<RoadmapPhaseDto>
     */
    public function weeksOneToTwoRoadmap(): array
    {
        return [...$this->weekOneMilestones(), ...$this->weekTwoAndPhaseTwoMilestones()];
    }

    /**
     * @return list<RoadmapPhaseDto>
     */
    private function weekOneMilestones(): array
    {
        return [
            new RoadmapPhaseDto(
                'Days 1-3',
                'Inventory & Secrets Hygiene',
                'Malik (Maintainer)',
                'planned',
                [
                    'Catalog all ~8 internal tools, hosting accounts, triggers, and API tokens.',
                    'Move Apps Script keys into PropertiesService.getScriptProperties() and web secrets into server .env.',
                    'Verify zero secrets live in Google Sheet cells or committed code.',
                ],
                'Read-only audit first — zero changes to live WordPress or OJS production.',
            ),
            new RoadmapPhaseDto(
                'Days 4-6',
                'Git Version Control & Verified Backups',
                'Malik (Maintainer)',
                'planned',
                [
                    'Put all Google Apps Scripts under Git version control via clasp for 1-click rollback.',
                    'Verify automated EU backups for OJS (PHP/DB) and all 4 WordPress journal sites.',
                    'Create safe test Sheet & staging copies before editing any production script.',
                ],
                'Zero blind edits on live Master Papers Sheet or Finance Sheet.',
            ),
        ];
    }

    /**
     * @return list<RoadmapPhaseDto>
     */
    private function weekTwoAndPhaseTwoMilestones(): array
    {
        return [
            new RoadmapPhaseDto(
                'Days 7-10',
                'Boring EU Monitoring & Stateless AI Switchboard',
                'Malik (Maintainer)',
                'planned',
                [
                    'Deploy Uptime Kuma (German/EU server) for HTTP/SSL checks + Apps Script push heartbeats.',
                    'Connect Sentry Frankfurt (de.sentry.io) with before_send PII/manuscript scrubbing.',
                    'Route AI tools through one tiny stateless EU router (eu.api.openai.com, store: false, ZDR).',
                ],
                'Not Tool #9 — proven off-the-shelf monitoring + one minimal stateless router.',
            ),
            new RoadmapPhaseDto(
                'Days 11-14',
                'Runbooks, DSGVO & BlnBDI Readiness',
                'Malik + Sara sign-off',
                'planned',
                [
                    'Write concise 1-page runbooks for each of the 8 tools.',
                    'Confirm signed Art. 28 AVV/DPAs (EU host, Sentry EU, OpenAI EU Project, Google CDPA).',
                    'Document BlnBDI 72-hour breach response steps and EU AI Act Art. 4/50 human-in-the-loop SOPs.',
                ],
                'Maintainer handles real-time alerts; Sara receives only a calm weekly digest.',
            ),
            new RoadmapPhaseDto(
                'Phase 2 (Later)',
                'Calm Unification Without Breaking Live DOIs',
                'Joint Planning',
                'deferred',
                [
                    'Only after Weeks 1-2 run quietly: simplify parallel Sheets trackers & OJS/WordPress workflows.',
                    'Pin or migrate Netlify Paper-Check backend to German EU VPS for zero-US manuscript posture.',
                ],
                'Zero disruption to live journal URLs, Crossref DOIs, Web of Science, or Scopus indexing.',
            ),
        ];
    }

    /**
     * @return list<DataTierDto>
     */
    public function dataTiers(): array
    {
        return [
            new DataTierDto(
                DataTier::Tier0Public,
                'Journal slugs, service health status, HTTP codes, SSL expiry, latency ms',
                true,
                'Public operational telemetry (no personal data)',
            ),
            new DataTierDto(
                DataTier::Tier1Operational,
                'Tool IDs, EU model IDs, sync counts (304/304), scrubbed error codes, opaque session keys',
                true,
                'DSGVO Art. 5(1)(c)/(e) minimized with 30-90d TTL & secure_delete',
            ),
            new DataTierDto(
                DataTier::Tier2Personal,
                'Author names, emails, ORCIDs, affiliations, peer-reviewer IBANs, client IP addresses',
                false,
                'DSGVO Art. 4(1) / Art. 25 — blocked from ops DB & scrubbed before Sentry/logs',
            ),
            new DataTierDto(
                DataTier::Tier3Confidential,
                'Unpublished manuscripts, abstracts, double-blind reviewer identities, API keys',
                false,
                '§ 2 Nr. 1 GeschGehG, UrhG & § 29(1) BDSG / Art. 15(4) GDPR — strictly prohibited',
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function complianceSummary(): array
    {
        return [
            'eu_ai_act' => [
                'art_4' => 'Staff AI Literacy SOPs documented for editors and editorial assistants.',
                'art_5_and_gdpr_22' => 'Strictly human-in-the-loop assistive checks — zero automated manuscript accept/reject decisions.',
                'art_50' => 'Clear AI transparency labeling wherever AI screening or drafting assists workflow.',
            ],
            'glossary' => [
                'blnbdi' => "BlnBDI is Berlin's official data protection authority; under GDPR, any confirmed personal-data breach must be reported within 72 hours.",
                'eu_openai_zdr' => 'eu.api.openai.com with "store": false routes requests to OpenAI\'s EU endpoint without storing prompts or training models (paired with a signed OpenAI API DPA).',
                'not_tool_9' => 'This screen is a visual blueprint only — production runs on Uptime Kuma (EU), Sentry Frankfurt, and one tiny stateless EU AI router.',
            ],
        ];
    }
}
