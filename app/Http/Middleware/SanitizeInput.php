<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SanitizeInput
{
    /**
     * Targeted SQLi/XSS patterns that avoid false positives on CSS/colors/anchors
     * (e.g. `#006B3F`, `#about`, `--dus-primary`, `/* comments *\/`).
     *
     * @var array<int, string>
     */
    private array $maliciousPatterns = [
        '/\bUNION\s+(ALL\s+)?SELECT\b/i',
        '/;\s*(DROP|DELETE|TRUNCATE|ALTER|EXEC|EXECUTE)\s+/i',
        '/\b(OR|AND)\s+[\'"]?\d+[\'"]?\s*=\s*[\'"]?\d+[\'"]?/i',
        '/<\s*script\b/i',
        '/\b(javascript|vbscript)\s*:/i',
        '/\bon(load|error|click|mouseover|focus)\s*=/i',
    ];

    /**
     * Fields that legitimately hold rich text, HTML, or CSS.
     *
     * @var array<int, string>
     */
    private array $skipFields = [
        'content',
        'full_content',
        'html',
        'css',
        'description',
        'body',
        'editor_content',
        'excerpt',
    ];

    /**
     * Authenticated admin route prefixes where `data` / `custom_props` hold
     * structured CMS/email payloads guarded by RBAC + output sanitization.
     *
     * @var array<int, string>
     */
    private array $adminPayloadPrefixes = [
        'backend/cms/*',
        'backend/newsletter/*',
        'backend/email-templates/*',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $skipAdminPayload = $request->user() !== null && $request->is(...$this->adminPayloadPrefixes);

        if ($this->checkForMaliciousInput($request->query->all(), false)) {
            return $this->blockRequest($request, 'query parameters');
        }

        if ($this->checkForMaliciousInput($request->request->all(), $skipAdminPayload)) {
            return $this->blockRequest($request, 'request body');
        }

        if ($request->isJson() && $this->checkForMaliciousInput($request->json()->all(), $skipAdminPayload)) {
            return $this->blockRequest($request, 'JSON payload');
        }

        return $next($request);
    }

    private function checkForMaliciousInput(mixed $input, bool $skipAdminPayload): bool
    {
        if (! is_array($input)) {
            return false;
        }

        foreach ($input as $key => $value) {
            if (is_string($key)) {
                if (in_array($key, $this->skipFields, true)) {
                    continue;
                }

                if ($skipAdminPayload && in_array($key, ['data', 'custom_props'], true)) {
                    continue;
                }
            }

            if (is_array($value)) {
                if ($this->checkForMaliciousInput($value, $skipAdminPayload)) {
                    return true;
                }
            } elseif (is_string($value) && $this->containsMaliciousPattern($value)) {
                logger()->warning('Malicious input blocked', [
                    'ip' => request()->ip(),
                    'url' => request()->fullUrl(),
                    'field' => $key,
                    'value' => substr($value, 0, 200),
                    'user_agent' => request()->userAgent(),
                ]);

                return true;
            }
        }

        return false;
    }

    private function containsMaliciousPattern(string $value): bool
    {
        foreach ($this->maliciousPatterns as $pattern) {
            if (preg_match($pattern, $value)) {
                return true;
            }
        }

        return false;
    }

    private function blockRequest(Request $request, string $location): Response
    {
        return response()->json([
            'message' => 'Request blocked due to suspicious input in '.$location,
            'error' => 'Invalid input detected',
        ], 400);
    }
}
