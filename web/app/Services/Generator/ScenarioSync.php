<?php

namespace App\Services\Generator;

use App\Models\TestCase;
use Illuminate\Support\Facades\DB;

final class ScenarioSync
{
    public function __construct(private readonly ScenarioUrlClient $client) {}

    /**
     * @param  array{api_key: string, model: string|null, base_url: string|null}|null  $llmConfig
     */
    public static function fingerprint(string $criteria, ?string $baseUrl, ?array $llmConfig = null): string
    {
        $material = trim($criteria)."\n".trim((string) $baseUrl);

        // F21: a model or provider change re-runs inference. The key never
        // enters the hash, so a key-only rotation keeps the synced rows.
        if ($llmConfig !== null) {
            $material .= "\n".trim((string) ($llmConfig['model'] ?? ''))
                ."\n".trim((string) ($llmConfig['base_url'] ?? ''));
        }

        return hash('sha256', $material);
    }

    /**
     * Replace the test case's scenarios with the service's inference.
     * Returns false when the service is unavailable or returns nothing usable.
     *
     * @param  array{api_key: string, model: string|null, base_url: string|null}|null  $llmConfig
     */
    public function apply(TestCase $testCase, string $criteria, ?string $baseUrl, ?array $llmConfig = null): bool
    {
        $rows = $this->client->suggest($testCase->name, $criteria, $baseUrl, $llmConfig);

        if ($rows === null) {
            return false;
        }

        DB::transaction(function () use ($testCase, $rows, $criteria, $baseUrl, $llmConfig): void {
            $testCase->scenarios()->delete();

            foreach ($rows as $row) {
                $testCase->scenarios()->create([
                    'name' => $row['name'],
                    'scenario_url' => $row['scenario_url'],
                ]);
            }

            $testCase->scenarios_synced_hash = self::fingerprint($criteria, $baseUrl, $llmConfig);
            $testCase->save();
        });

        return true;
    }
}
