<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Jasontorres\CloudView\Database\ConnectionManager;
use Jasontorres\CloudView\Database\Exporter;
use Jasontorres\CloudView\Database\TableBrowser;
use Jasontorres\CloudView\Exceptions\CloudViewException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class CloudviewController extends Controller
{
    public function __construct(
        private readonly ConnectionManager $connections,
        private readonly TableBrowser $browser,
        private readonly Exporter $exporter,
    ) {}

    public function index(): Response
    {
        $apiPrefix = trim((string) config('cloudview.api_prefix', 'api/cloudview'), '/');

        return response()
            ->view('cloudview::index', [
                'apiBase' => url($apiPrefix),
                'allowApplication' => (bool) config('cloudview.allow_application_connection'),
                'presetEnabled' => (bool) config('cloudview.preset.enabled'),
                'perPage' => (int) config('cloudview.per_page', 25),
            ])
            ->header('Cache-Control', 'no-store, private')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('X-Content-Type-Options', 'nosniff');
    }

    public function connect(Request $request): JsonResponse
    {
        return $this->attempt(function () use ($request) {
            return [
                'connected' => true,
                'connection' => $this->connections->establish($request->all()),
            ];
        });
    }

    public function disconnect(): JsonResponse
    {
        $this->connections->disconnect();

        return $this->json(['connected' => false]);
    }

    public function session(): JsonResponse
    {
        return $this->attempt(function () {
            try {
                $this->connections->connectionName();
            } catch (CloudViewException $e) {
                if ($e->status === 409) {
                    return ['connected' => false];
                }

                throw $e;
            }

            return [
                'connected' => true,
                'connection' => $this->connections->summary(),
                'tables' => $this->browser->tables(),
            ];
        });
    }

    public function tables(): JsonResponse
    {
        return $this->attempt(fn () => [
            'tables' => $this->browser->tables(),
            'connection' => $this->connections->summary(),
        ]);
    }

    public function rows(Request $request, string $table): JsonResponse
    {
        return $this->attempt(fn () => $this->browser->rows($table, $request));
    }

    public function export(Request $request, string $table, string $format): StreamedResponse|JsonResponse
    {
        try {
            return $this->exporter->download($request, $table, $format);
        } catch (ValidationException $e) {
            throw $e;
        } catch (CloudViewException $e) {
            return $this->json(['message' => $e->getMessage()], $e->status);
        } catch (Throwable $e) {
            Log::warning('CloudView export failed.', ['error' => $e->getMessage()]);

            return $this->json(['message' => 'CloudView could not export that table.'], 500);
        }
    }

    private function attempt(callable $callback): JsonResponse
    {
        try {
            $result = $callback();

            return $result instanceof JsonResponse ? $result : $this->json($result);
        } catch (ValidationException $e) {
            throw $e;
        } catch (CloudViewException $e) {
            return $this->json(['message' => $e->getMessage()], $e->status);
        } catch (Throwable $e) {
            Log::warning('CloudView request failed.', ['error' => $e->getMessage()]);

            return $this->json(['message' => 'CloudView could not complete that request.'], 500);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status, [
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
