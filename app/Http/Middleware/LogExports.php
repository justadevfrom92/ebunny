<?php

namespace App\Http\Middleware;

use App\Models\ExportLog;
use App\Support\ExportStamp;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sheriff → Export Log: any admin page that hands back a file (a download, an export, a PDF) is logged with who,
 * what file, which page, when and from where. Pages and previews shown in the browser aren't.
 */
class LogExports
{
    private const FILE_TYPES = ['text/csv' => 'csv', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx', 'application/pdf' => 'pdf',
        'application/zip' => 'zip', 'text/tab-separated-values' => 'txt', 'application/json' => null, 'text/plain' => 'txt', 'application/octet-stream' => 'file'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $user = Auth::guard('web')->user();
        if (! $user || ! $request->isMethod('GET') || $response->getStatusCode() !== 200) {
            return $response;
        }
        $disposition = (string) $response->headers->get('Content-Disposition');
        $mime = strtolower(trim(explode(';', (string) $response->headers->get('Content-Type'))[0]));
        $type = self::FILE_TYPES[$mime] ?? null;
        if (! $disposition && ! in_array($type, ['csv', 'xlsx', 'pdf', 'zip'], true)) {
            return $response;   // an ordinary page (or JSON the page loads)
        }
        if (in_array($type, ['csv', 'txt'], true) && ($stamp = ExportStamp::text($user))) {
            $this->stamp($response, $stamp, $type === 'csv' ? ',' : "\t");
        }
        preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";]+)"?/i', $disposition, $m);
        $bytes = $response instanceof BinaryFileResponse ? $response->getFile()->getSize() : (strlen((string) $response->getContent()) ?: null);
        ExportLog::create(['user_id' => $user->id, 'impersonator_id' => $request->session()->get('impersonator_id'),
            'file' => isset($m[1]) ? mb_substr(rawurldecode($m[1]), 0, 255) : null, 'type' => $type ?? (isset($m[1]) ? strtolower(pathinfo($m[1], PATHINFO_EXTENSION)) : null),
            'bytes' => $bytes, 'route' => $request->route()?->getName(), 'url' => mb_substr($request->getRequestUri(), 0, 500), 'ip' => $request->ip(), 'created_at' => now()]);

        return $response;
    }

    /** Add the "Exported by …" line to a CSV or tab file made without App\Support\Export (once) */
    private function stamp(Response $response, string $stamp, string $sep): void
    {
        $line = "\n".'"'.str_replace('"', '""', $stamp).'"'."\n";
        if ($response instanceof StreamedResponse) {
            $inner = $response->getCallback();
            $response->setCallback(function () use ($inner, $line) {
                ob_start();
                $inner();
                $out = (string) ob_get_clean();
                echo str_contains($out, ExportStamp::MARK) ? $out : rtrim($out, "\n").$line;
            });

            return;
        }
        if ($response instanceof BinaryFileResponse) {
            return;   // a stored file; stamped when it was made
        }
        $body = (string) $response->getContent();
        if ($body !== '' && ! str_contains($body, ExportStamp::MARK)) {
            $response->setContent(rtrim($body, "\n").$line);
        }
    }
}
