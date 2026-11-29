<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const EXPECTED_ROWS = 57513;

    private const CHUNK_SIZE = 500;

    private const HEADERS = [
        'villageCode',
        'villageNameEnglish',
        'villageNameLocal',
        'villageCensus2011Code',
        'subdistrictCode',
        'subdistrictNameEnglish',
        'subdistrictNameLocal',
        'subdistrictCensus2011Code',
        'districtCode',
        'districtNameEnglish',
        'districtNameLocal',
        'districtCensus2011Code',
        'stateCode',
        'stateNameEnglish',
        'stateNameLocal',
        'stateCensus2011Code',
        'data_gov_update_date',
    ];

    private const REQUIRED_COLUMNS = [
        'villageCode',
        'villageNameEnglish',
        'subdistrictCode',
        'subdistrictNameEnglish',
        'districtCode',
        'districtNameEnglish',
        'stateCode',
        'stateNameEnglish',
    ];

    private const NULLABLE_COLUMNS = [
        'villageNameLocal',
        'villageCensus2011Code',
        'subdistrictNameLocal',
        'subdistrictCensus2011Code',
        'districtNameLocal',
        'districtCensus2011Code',
        'stateNameLocal',
        'stateCensus2011Code',
        'data_gov_update_date',
    ];

    public function up(): void
    {
        $path = database_path('data/mp_villages_master.csv');

        if (!is_file($path)) {
            throw new RuntimeException("Village CSV not found: {$path}");
        }

        if (!Schema::hasTable('villages')) {
            throw new RuntimeException('Villages table does not exist.');
        }

        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Unable to open village CSV.');
        }

        try {
            $headers = fgetcsv($handle, 0, ',', '"', '');

            if ($headers === false) {
                throw new RuntimeException('Village CSV is empty.');
            }

            $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', $headers[0]);

            if ($headers !== self::HEADERS) {
                throw new RuntimeException(
                    'Village CSV headers do not match expected columns.'
                );
            }

            DB::transaction(function () use ($handle) {
                $existingCount = DB::table('villages')->count();

                if (
                    $existingCount !== 0
                    && $existingCount !== self::EXPECTED_ROWS
                ) {
                    throw new RuntimeException(
                        "Villages table has {$existingCount} rows; expected 0 or "
                        . self::EXPECTED_ROWS . '.'
                    );
                }

                $existingCodes = $existingCount > 0
                    ? DB::table('villages')->pluck('villageCode')->all()
                    : [];

                $seenCodes = [];
                $batch = [];
                $rowCount = 0;

                while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                    if ($row === [null]) {
                        continue;
                    }

                    if (count($row) !== count(self::HEADERS)) {
                        throw new RuntimeException(
                            'Invalid column count at CSV record ' . ($rowCount + 2)
                        );
                    }

                    $record = array_combine(self::HEADERS, $row);
                    $code = trim((string) $record['villageCode']);

                    if ($code === '') {
                        throw new RuntimeException(
                            'Blank villageCode at CSV record ' . ($rowCount + 2)
                        );
                    }

                    if (isset($seenCodes[$code])) {
                        throw new RuntimeException("Duplicate villageCode: {$code}");
                    }

                    $seenCodes[$code] = true;
                    $record['villageCode'] = $code;

                    foreach (self::REQUIRED_COLUMNS as $column) {
                        if (trim((string) $record[$column]) === '') {
                            throw new RuntimeException(
                                "Missing {$column} for villageCode {$code}"
                            );
                        }
                    }

                    foreach (self::NULLABLE_COLUMNS as $column) {
                        if (trim((string) $record[$column]) === '') {
                            $record[$column] = null;
                        }
                    }

                    $rowCount++;

                    if ($existingCount === 0) {
                        $batch[] = $record;

                        if (count($batch) >= self::CHUNK_SIZE) {
                            DB::table('villages')->insert($batch);
                            $batch = [];
                        }
                    }
                }

                if ($rowCount !== self::EXPECTED_ROWS) {
                    throw new RuntimeException(
                        'Expected ' . self::EXPECTED_ROWS
                        . " records, found {$rowCount}."
                    );
                }

                if ($existingCount > 0) {
                    $csvCodes = array_map('strval', array_keys($seenCodes));
                    $databaseCodes = array_map('strval', $existingCodes);

                    sort($csvCodes, SORT_STRING);
                    sort($databaseCodes, SORT_STRING);

                    if ($csvCodes !== $databaseCodes) {
                        throw new RuntimeException(
                            'Existing village codes do not match CSV. Import cancelled.'
                        );
                    }

                    return;
                }

                if ($batch !== []) {
                    DB::table('villages')->insert($batch);
                }

                $finalCount = DB::table('villages')->count();

                if ($finalCount !== self::EXPECTED_ROWS) {
                    throw new RuntimeException(
                        "Import verification failed: {$finalCount} villages found."
                    );
                }
            });
        } finally {
            fclose($handle);
        }
    }

    public function down(): void
    {
        // Preserve master reference data on rollback.
        // migrate:fresh drops the villages table itself.
    }
};
