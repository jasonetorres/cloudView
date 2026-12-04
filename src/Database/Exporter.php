<?php

declare(strict_types=1);

namespace Jasontorres\CloudView\Database;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Jasontorres\CloudView\Exceptions\CloudViewException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class Exporter
{
    public function __construct(
        private readonly TableBrowser $browser,
        private readonly XlsxWriter $xlsx,
    ) {}

    public function download(Request $request, string $table, string $format): StreamedResponse
    {
        $prepared = $this->browser->prepare($table, $request);
        $limit = $format === 'pdf'
            ? max(1, (int) config('cloudview.pdf_max_rows', 500))
            : max(1, (int) config('cloudview.export_max_rows', 50000));
        $total = (clone $prepared['query'])->count();
        $truncated = $total > $limit;
        $query = $prepared['query']->limit($limit);
        $columns = $this->browser->describe($prepared['columns']);
        $headers = array_column($columns, 'name');
        $filename = $prepared['table'].'.'.$format;

        $common = [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'X-CloudView-Truncated' => $truncated ? '1' : '0',
            'X-CloudView-Export-Limit' => (string) $limit,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        return match ($format) {
            'csv' => $this->csv($query, $headers, $columns, $common),
            'json' => $this->json($query, $columns, $common),
            'xlsx' => $this->xlsxDownload($query, $prepared['table'], $headers, $columns, $common),
            'pdf' => $this->pdf($query, $prepared['table'], $columns, $truncated, $limit, $common),
            default => throw new CloudViewException('That export format is not supported.', 404),
        };
    }

    /**
     * @param  list<string>  $headers
     * @param  list<array{name: string, type: string}>  $columns
     * @param  array<string, string>  $http
     */
    private function csv(mixed $query, array $headers, array $columns, array $http): StreamedResponse
    {
        $http['Content-Type'] = 'text/csv; charset=UTF-8';

        return response()->stream(function () use ($query, $headers, $columns) {
            $out = fopen('php://output', 'wb');

            if ($out === false) {
                return;
            }

            fwrite($out, "\xEF\xBB\xBF");
            $this->putCsv($out, $headers);

            foreach ($query->cursor() as $row) {
                $presented = $this->browser->present((array) $row, $columns);
                $line = [];

                foreach ($headers as $header) {
                    $line[] = $this->spreadsheet($presented[$header] ?? null);
                }

                $this->putCsv($out, $line);
            }

            fclose($out);
        }, 200, $http);
    }

    /**
     * @param  list<array{name: string, type: string}>  $columns
     * @param  array<string, string>  $http
     */
    private function json(mixed $query, array $columns, array $http): StreamedResponse
    {
        $http['Content-Type'] = 'application/json; charset=UTF-8';

        return response()->stream(function () use ($query, $columns) {
            echo "[\n";
            $first = true;

            foreach ($query->cursor() as $row) {
                if (! $first) {
                    echo ",\n";
                }

                echo json_encode(
                    $this->browser->present((array) $row, $columns),
                    JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
                );
                $first = false;
            }

            echo "\n]\n";
        }, 200, $http);
    }

    /**
     * @param  list<string>  $headers
     * @param  list<array{name: string, type: string}>  $columns
     * @param  array<string, string>  $http
     */
    private function xlsxDownload(mixed $query, string $table, array $headers, array $columns, array $http): StreamedResponse
    {
        $http['Content-Type'] = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        $rows = (function () use ($query, $headers, $columns) {
            foreach ($query->cursor() as $row) {
                $presented = $this->browser->present((array) $row, $columns);
                $line = [];

                foreach ($headers as $header) {
                    $line[] = $this->spreadsheet($presented[$header] ?? null);
                }

                yield $line;
            }
        })();

        $path = $this->xlsx->write($table, $headers, $rows);

        return response()->stream(function () use ($path) {
            $handle = fopen($path, 'rb');

            if ($handle !== false) {
                fpassthru($handle);
                fclose($handle);
            }

            if (is_file($path)) {
                unlink($path);
            }
        }, 200, $http);
    }

    /**
     * @param  list<array{name: string, type: string}>  $columns
     * @param  array<string, string>  $http
     */
    private function pdf(mixed $query, string $table, array $columns, bool $truncated, int $limit, array $http): StreamedResponse
    {
        $http['Content-Type'] = 'application/pdf';
        $records = [];

        foreach ($query->cursor() as $row) {
            $records[] = $this->browser->present((array) $row, $columns);
        }

        try {
            $options = new Options;
            $options->set('isRemoteEnabled', false);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($this->pdfHtml($table, $columns, $records, $truncated, $limit));
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();
            $binary = $dompdf->output();
        } catch (Throwable $e) {
            throw new CloudViewException('Could not build the PDF export.', 500, $e);
        }

        return response()->stream(function () use ($binary) {
            echo $binary;
        }, 200, $http);
    }

    /**
     * @param  list<array{name: string, type: string}>  $columns
     * @param  list<array<string, mixed>>  $records
     */
    private function pdfHtml(string $table, array $columns, array $records, bool $truncated, int $limit): string
    {
        $head = '';

        foreach ($columns as $column) {
            $label = htmlspecialchars($column['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $head .= '<th>'.$label.($column['masked'] ?? false ? ' (hidden)' : '').'</th>';
        }

        $body = '';

        foreach ($records as $record) {
            $body .= '<tr>';

            foreach ($columns as $column) {
                $value = $record[$column['name']] ?? null;
                $text = htmlspecialchars($this->clip($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $body .= '<td>'.$text.'</td>';
            }

            $body .= '</tr>';
        }

        $note = $truncated
            ? '<p>Showing the first '.htmlspecialchars((string) $limit, ENT_QUOTES, 'UTF-8').' matching rows.</p>'
            : '';

        $title = htmlspecialchars($table, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>'
            .'body{font-family:DejaVu Sans,sans-serif;font-size:11px;color:#1c1915}'
            .'table{border-collapse:collapse;width:100%}th,td{border:1px solid #d8d2c6;padding:4px 6px;vertical-align:top;word-break:break-word}'
            .'th{background:#f3f1eb;text-align:left}</style></head><body>'
            .'<h1>'.$title.'</h1>'.$note.'<table><thead><tr>'.$head.'</tr></thead><tbody>'.$body.'</tbody></table></body></html>';
    }

    /**
     * @param  resource  $out
     * @param  list<string>  $fields
     */
    private function putCsv($out, array $fields): void
    {
        if (PHP_VERSION_ID >= 80400) {
            fputcsv($out, $fields, ',', '"', '', "\n");

            return;
        }

        fputcsv($out, $fields, ',', '"', '\\', "\n");
    }

    private function spreadsheet(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $text = is_scalar($value) ? (string) $value : (string) json_encode($value);

        if (preg_match('/^[=+@\t\r]/', $text) === 1 || preg_match('/^-\D/', $text) === 1) {
            return "'".$text;
        }

        return $text;
    }

    private function clip(mixed $value): string
    {
        $text = $value === null ? 'null' : (is_scalar($value) ? (string) $value : (string) json_encode($value));

        if (mb_strlen($text) > 500) {
            return mb_substr($text, 0, 500).'…';
        }

        return $text;
    }
}
