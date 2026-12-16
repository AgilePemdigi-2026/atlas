<?php

namespace App\Http\Controllers;

use App\Models\TestCase;
use App\Services\Generator\LlmTestClient;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        $user = $request->user();

        // A failed load must not look like an empty history, so the two
        // states are reported separately.
        try {
            $testCases = TestCase::query()
                ->whereHas('collection', fn ($query) => $query->where('user_id', $user->user_id))
                ->withCount('scenarios')
                ->latest()
                ->orderByDesc('test_case_id')
                ->paginate(6)
                ->fragment('history');
        } catch (QueryException) {
            return view('profile', [
                'user' => $user,
                'testCases' => null,
                'historyError' => true,
            ]);
        }

        return view('profile', [
            'user' => $user,
            'testCases' => $testCases,
            'historyError' => false,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:256'],
            'email' => ['required', 'string', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->user_id, 'user_id')],
        ]);

        $user->update($data);

        return redirect()->route('profile')->with('status', 'Changes saved successfully.');
    }

    public function updateLlmConfig(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($request->boolean('llm_clear')) {
            $user->update([
                'llm_base_url' => null,
                'llm_model' => null,
                'llm_api_key' => null,
            ]);

            return redirect()->route('profile')->with('status', 'LLM configuration saved.');
        }

        $validated = $request->validate($this->llmConfigRules());
        $config = $this->effectiveLlmConfig($user, $validated);

        $errors = $this->llmConfigErrors($config);

        if ($errors !== []) {
            return redirect()->route('profile')
                ->withErrors($errors)
                ->withInput();
        }

        $user->update([
            'llm_api_key' => $config['api_key'],
            'llm_model' => $config['model'],
            'llm_base_url' => $config['base_url'],
        ]);

        return redirect()->route('profile')->with('status', 'LLM configuration saved.');
    }

    public function testLlmConfig(Request $request): JsonResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), $this->llmConfigRules());

        if ($validator->fails()) {
            return response()->json([
                'ok' => false,
                'copy' => $validator->errors()->first(),
            ], 422);
        }

        $config = $this->effectiveLlmConfig($user, $validator->validated());

        if ($this->llmConfigErrors($config) !== []) {
            return response()->json([
                'ok' => false,
                'copy' => 'Enter an API key and a model first.',
            ], 422);
        }

        $result = (new LlmTestClient(
            url: (string) config('services.generator.url'),
            key: (string) config('services.generator.key'),
            timeout: (int) config('services.generator.llm_test_timeout'),
        ))->test($config);

        return response()->json($result);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function llmConfigRules(): array
    {
        $baseUrl = function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }

            $parts = parse_url((string) $value);
            $host = is_array($parts) ? ($parts['host'] ?? null) : null;
            $scheme = is_array($parts) ? ($parts['scheme'] ?? null) : null;
            $loopback = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
            $valid = is_array($parts)
                && ($scheme === 'https' || ($scheme === 'http' && $loopback))
                && is_string($host) && $host !== ''
                && ! isset($parts['user'])
                && ! isset($parts['pass'])
                && ! isset($parts['query'])
                && ! isset($parts['fragment']);

            if (! $valid) {
                $fail('Enter a valid LLM base URL.');
            }
        };

        return [
            'llm_api_key' => ['nullable', 'string', 'max:512'],
            'llm_model' => ['nullable', 'string', 'max:256'],
            'llm_base_url' => ['nullable', 'string', 'max:512', 'url', $baseUrl],
        ];
    }

    /**
     * Merge submitted values over the saved config. A blank key keeps the saved key.
     *
     * @param  array<string, mixed>  $validated
     * @return array{api_key: string|null, model: string|null, base_url: string|null}
     */
    private function effectiveLlmConfig(object $user, array $validated): array
    {
        $submittedKey = trim((string) ($validated['llm_api_key'] ?? ''));
        $savedKey = is_string($user->llm_api_key) ? trim($user->llm_api_key) : '';
        $model = trim((string) ($validated['llm_model'] ?? ''));
        $baseUrl = trim((string) ($validated['llm_base_url'] ?? ''));

        return [
            'api_key' => $submittedKey !== '' ? $submittedKey : ($savedKey !== '' ? $savedKey : null),
            'model' => $model === '' ? null : $model,
            'base_url' => $baseUrl === '' ? null : $baseUrl,
        ];
    }

    /**
     * @param  array{api_key: string|null, model: string|null, base_url: string|null}  $config
     * @return array<string, string>
     */
    private function llmConfigErrors(array $config): array
    {
        if ($config['api_key'] === null) {
            return ['llm_api_key' => 'Enter an API key.'];
        }

        if ($config['model'] === null) {
            return ['llm_model' => 'Enter a model name.'];
        }

        return [];
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
