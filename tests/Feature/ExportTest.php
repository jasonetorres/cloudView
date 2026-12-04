<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;

it('exports csv with real escaping, formula neutralization, and masked columns', function () {
    $path = $this->sqliteDatabase([
        'people' => [
            'blueprint' => function (Blueprint $table) {
                $table->increments('id');
                $table->string('name');
                $table->text('note');
                $table->string('password');
                $table->string('formula');
            },
            'rows' => [
                [
                    'name' => 'Smith, Jr.',
                    'note' => "line1\nline2 \"quoted\"",
                    'password' => 'super-secret-value',
                    'formula' => '=1+1',
                ],
            ],
        ],
    ]);

    $this->browseLocal();
    $this->connectSqlite($path)->assertOk();

    $response = $this->get('/api/cloudview/tables/people/export/csv');
    $response->assertOk();
    expect($response->headers->get('content-type'))->toContain('text/csv');

    $csv = $response->streamedContent();
    expect($csv)->toStartWith("\xEF\xBB\xBF");
    expect($csv)->not->toContain('super-secret-value');

    $handle = fopen('php://memory', 'r+');
    fwrite($handle, substr($csv, 3));
    rewind($handle);
    $header = fgetcsv($handle);
    $row = fgetcsv($handle);
    fclose($handle);

    expect($header)->toContain('name');
    expect($header)->toContain('note');
    expect($row[array_search('name', $header, true)])->toBe('Smith, Jr.');
    expect($row[array_search('note', $header, true)])->toBe("line1\nline2 \"quoted\"");
    expect($row[array_search('password', $header, true)])->toBe('********');
    expect($row[array_search('formula', $header, true)])->toBe("'=1+1");
});

it('writes an xlsx workbook without the raw secret', function () {
    $path = $this->sqliteDatabase([
        'people' => [
            'blueprint' => function (Blueprint $table) {
                $table->increments('id');
                $table->string('name');
                $table->string('password');
                $table->string('formula');
            },
            'rows' => [
                [
                    'name' => 'Smith, Jr.',
                    'password' => 'super-secret-value',
                    'formula' => '=1+1',
                ],
            ],
        ],
    ]);

    $this->browseLocal();
    $this->connectSqlite($path)->assertOk();

    $response = $this->get('/api/cloudview/tables/people/export/xlsx');
    $response->assertOk();

    $file = tempnam(sys_get_temp_dir(), 'cloudview-xlsx');
    file_put_contents($file, $response->streamedContent());
    $zip = new ZipArchive;
    expect($zip->open($file))->toBeTrue();
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($file);

    expect($sheet)->toContain('Smith, Jr.');
    expect($sheet)->toContain('********');
    expect(html_entity_decode($sheet, ENT_QUOTES | ENT_XML1))->toContain("'=1+1");
    expect($sheet)->not->toContain('super-secret-value');
});

it('exports json and a pdf without the raw secret', function () {
    $path = $this->sqliteDatabase([
        'people' => [
            'blueprint' => function (Blueprint $table) {
                $table->increments('id');
                $table->string('name');
                $table->string('password');
            },
            'rows' => [
                ['name' => 'Ada', 'password' => 'super-secret-value'],
            ],
        ],
    ]);

    $this->browseLocal();
    $this->connectSqlite($path)->assertOk();

    $json = $this->get('/api/cloudview/tables/people/export/json');
    $json->assertOk();
    $decoded = json_decode($json->streamedContent(), true);
    expect($decoded[0]['name'])->toBe('Ada');
    expect($decoded[0]['password'])->toBe('********');
    expect($json->streamedContent())->not->toContain('super-secret-value');

    $pdf = $this->get('/api/cloudview/tables/people/export/pdf');
    $pdf->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf');
    $binary = $pdf->streamedContent();
    expect($binary)->toStartWith('%PDF');
    expect($binary)->not->toContain('super-secret-value');
});
