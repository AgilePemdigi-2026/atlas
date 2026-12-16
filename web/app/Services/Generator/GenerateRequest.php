<?php

namespace App\Services\Generator;

final readonly class GenerateRequest
{
    /**
     * @param  array<int, array{name: string, scenario_url: string}>  $scenarios
     * @param  array{login_url: string|null, credentials: array<string, string>, submit_selector: ?string, success_indicator: ?string}|null  $authProfile
     * @param  array{api_key: string, model: string|null, base_url: string|null}|null  $llmConfig
     */
    public function __construct(
        public int $testCaseId,
        public string $userStory,
        public string $acceptanceCriteria,
        public ?string $baseUrl,
        public array $scenarios,
        public ?array $authProfile = null,
        public ?array $llmConfig = null,
    ) {}

    /**
     * Service payload. Exactly the defined fields — the service forbids extras.
     * Credentials travel only inside auth_profile, never as free text.
     *
     * @return array<string, mixed>
     */
    public function toPayload(): array
    {
        $payload = [
            'test_case_id' => $this->testCaseId,
            'user_story' => $this->userStory,
            'acceptance_criteria' => $this->acceptanceCriteria,
            'base_url' => $this->baseUrl,
            'scenarios' => $this->scenarios,
            'auth_profile' => $this->authProfile,
            'options' => ['max_retries' => 3],
        ];

        if ($this->llmConfig !== null) {
            $payload['llm_config'] = array_filter($this->llmConfig, fn ($value) => $value !== null);
        }

        return $payload;
    }
}
