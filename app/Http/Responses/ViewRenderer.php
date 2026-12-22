<?php

declare(strict_types=1);

namespace App\Http\Responses;

use App\Security\PathGuard;
use Throwable;

final readonly class ViewRenderer
{
    public function __construct(
        private string $viewsBasePath,
    ) {
    }

    public function exists(string $template): bool
    {
        try {
            PathGuard::resolveWithin($this->viewsBasePath, $template . '.php');
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Renders a PHP template cleanly in an isolated scope; templates read $data directly.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        $templatePath = PathGuard::resolveWithin($this->viewsBasePath, $template . '.php');

        return self::isolateInclude($templatePath, $data);
    }

    /**
     * @param array<string, mixed> $data
     */
    private static function isolateInclude(string $templatePath, array $data): string
    {
        $render = static function (string $filePath, array $data): string {
            $baseLevel = ob_get_level();
            ob_start();
            try {
                require $filePath;
                $output = ob_get_clean();
                return is_string($output) ? $output : '';
            } catch (Throwable $e) {
                while (ob_get_level() > $baseLevel) {
                    ob_end_clean();
                }
                throw $e;
            }
        };

        return $render($templatePath, $data);
    }
}
