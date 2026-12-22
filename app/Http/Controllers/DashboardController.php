<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Request;
use App\Http\Responses\Response;
use App\Http\Responses\ViewRenderer;
use App\Security\CsrfTokenManager;
use App\Security\SessionManager;
use App\Services\DashboardService;

final readonly class DashboardController
{
    public function __construct(
        private DashboardService $dashboard,
        private ViewRenderer $views,
        private SessionManager $sessions,
        private CsrfTokenManager $csrf,
    ) {
    }

    public function index(Request $request): Response
    {
        $sessionKey = $this->sessions->demoSessionKey();
        $viewData = [
            'snapshot' => $this->dashboard->snapshot($sessionKey),
            'csrf_token' => $this->csrf->token(),
            'csp_nonce' => $request->attributeString('csp_nonce'),
            'request_id' => $request->attributeString('request_id'),
        ];

        $html = $this->views->exists('pages/dashboard')
            ? $this->views->render('pages/dashboard', $viewData)
            : $this->renderBootstrapShell($viewData['csrf_token']);

        return Response::html($html);
    }

    private function renderBootstrapShell(string $csrfToken): string
    {
        return '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<meta name="csrf-token" content="' . e($csrfToken) . '">'
            . '<title>DSRPT Operations Control Room</title></head>'
            . '<body><main><h1>DSRPT Operations Control Room &amp; Stabilization Blueprint</h1>'
            . '<p>Simulated Phase 1 stabilization blueprint active (Tier 0–1 metadata only).</p>'
            . '</main></body></html>';
    }
}
