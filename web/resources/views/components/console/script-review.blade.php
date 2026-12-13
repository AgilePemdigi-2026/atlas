@props(['testCase'])

@php
    $script = $testCase->generatedScript;
@endphp

@if ($script)
    @php
        $filename = \App\Http\Controllers\ConsoleController::scriptFilename($testCase);
        $lines = preg_split('/\R/', rtrim($script->content));
        $tones = [
            'completed' => ['Script generated successfully', '✓', 'border-[#D4EEDB] bg-[#EDF9F0] text-[#248940] dark:border-green-800 dark:bg-green-900/30 dark:text-green-300'],
            'partial' => ['Script partially generated', '!', 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-300'],
            'failed' => ['Script generation failed', '✕', 'border-red-200 bg-red-50 text-[#BA3D4A] dark:border-red-800 dark:bg-red-900/30 dark:text-red-300'],
        ];
        [$title, $icon, $tone] = $tones[$script->status->value];
    @endphp

    <div class="flex flex-col gap-4">
        <div class="flex items-center gap-3 rounded-[10px] border px-3.5 py-3 {{ $tone }}">
            <span class="grid size-[22px] flex-none place-items-center rounded-full border border-current text-sm" aria-hidden="true">{{ $icon }}</span>
            <div class="flex flex-col gap-0.5">
                <span class="text-[11px] font-bold">{{ $title }}</span>
                <span class="text-[11px] opacity-80">Scenario count: {{ $testCase->scenarios_count }} · {{ $testCase->name }}</span>
                @if ($script->unresolved_step)
                    <span class="text-[11px] opacity-80">Unresolved step: {{ $script->unresolved_step }}</span>
                @endif
            </div>
        </div>

        @if ($script->run_status !== null)
            @php
                $runTones = [
                    'passed' => 'border-[#D4EEDB] bg-[#EDF9F0] text-[#248940] dark:border-green-800 dark:bg-green-900/30 dark:text-green-300',
                    'failed' => 'border-red-200 bg-red-50 text-[#BA3D4A] dark:border-red-800 dark:bg-red-900/30 dark:text-red-300',
                    'error' => 'border-red-200 bg-red-50 text-[#BA3D4A] dark:border-red-800 dark:bg-red-900/30 dark:text-red-300',
                    'timeout' => 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-300',
                ];
            @endphp
            <div class="flex flex-col gap-2 rounded-[10px] border px-3.5 py-3 {{ $runTones[$script->run_status->value] }}">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-[11px] font-bold">Last run: {{ ucfirst($script->run_status->value) }}</span>
                    @if ($script->ran_at)
                        <span class="text-[11px] opacity-80">{{ $script->ran_at->timezone('Asia/Jakarta')->locale('en')->translatedFormat('d M Y · H.i') }}</span>
                    @endif
                </div>
                @foreach ($script->run_results ?? [] as $row)
                    <span class="text-[11px]">
                        Scenario {{ $row['index'] ?? '' }}: {{ $row['status'] ?? '' }}@if (! empty($row['detail'])) — {{ $row['detail'] }}@endif
                    </span>
                @endforeach
                <details>
                    <summary class="cursor-pointer text-[11px] font-bold">Run output</summary>
                    <pre class="mt-2 max-h-[300px] overflow-auto font-mono text-[11px] whitespace-pre-wrap">{{ $script->run_output }}</pre>
                </details>
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-col gap-1">
                <span class="font-display text-[13px] font-bold text-body dark:text-slate-100">{{ $filename }}</span>
                <span class="text-[11px] text-subtle dark:text-slate-400">Python 3 · Selenium 4 · Review before running</span>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @if ($script->status->value === 'completed')
                    @php
                        $activeRunId = $script->currentRunState()?->isActive() ? $script->current_run_id : null;
                    @endphp
                    <form method="POST" action="{{ route('test-cases.script.run', $testCase) }}" data-run-form
                        @if ($activeRunId)
                            data-status-url="{{ route('test-cases.script.run-status', [$testCase, $activeRunId]) }}"
                            data-frame-url="{{ route('test-cases.script.run-frame', [$testCase, $activeRunId]) }}"
                        @endif
                    >
                        @csrf
                        <button type="submit" data-run-button class="console-btn-primary h-9 px-4 text-xs">{{ $activeRunId ? 'Lihat proses tes' : 'Run Test' }}</button>
                    </form>

                    <dialog data-run-popup aria-labelledby="run-preview-title"
                        class="m-auto w-11/12 max-w-3xl overflow-hidden rounded-[11px] border border-[#2D3449] bg-[#161B2E] text-slate-100 shadow-2xl backdrop:bg-black/60">
                        <div class="flex items-center justify-between gap-3 border-b border-[#30374B] bg-[#1D2338] px-4 py-3">
                            <h2 id="run-preview-title" class="text-sm font-semibold">Live browser</h2>
                            <form method="dialog">
                                <button autofocus class="rounded px-2 py-1 text-xs text-slate-300 hover:text-white">Tutup</button>
                            </form>
                        </div>
                        <img data-run-frame hidden alt="Tampilan browser saat tes berjalan" class="max-h-[60vh] w-full bg-black object-contain">
                        <p data-run-popup-status role="status" class="px-4 py-3 text-xs text-slate-300">Menyiapkan tes…</p>
                    </dialog>
                @endif
                <a href="{{ route('test-cases.script.download', $testCase) }}"
                    class="console-btn-primary h-9 px-4 text-xs">Download Script</a>
            </div>
        </div>

        <div class="overflow-hidden rounded-[11px] border border-[#2D3449] bg-[#161B2E] shadow-lg">
            <div class="flex items-center gap-3 border-b border-[#30374B] bg-[#1D2338] px-4 py-3">
                <span class="flex gap-1.5" aria-hidden="true">
                    <i class="size-1.5 rounded-full bg-[#EF6C62]"></i>
                    <i class="size-1.5 rounded-full bg-[#E9BD55]"></i>
                    <i class="size-1.5 rounded-full bg-[#54C76E]"></i>
                </span>
                <span class="font-mono text-[11px] text-[#8B93A7]">{{ $filename }}</span>
                <span class="ml-auto font-mono text-[11px] text-[#8B93A7]">Python · Selenium</span>
            </div>

            <div class="max-h-[450px] overflow-auto py-5 font-mono text-xs/[1.8]">
                @foreach ($lines as $line)
                    @php $isKeyword = preg_match('/^(from|import|def|class)\b/', $line) === 1; @endphp
                    <div class="flex min-w-max">
                        <span class="w-[52px] flex-none pr-4 text-right text-[#555F76] select-none">{{ str_pad($loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                        <span @class(['pr-6 whitespace-pre', 'text-[#AEB1FF]' => $isKeyword, 'text-[#BDC6D8]' => ! $isKeyword])>{{ $line }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@else
    <p class="text-sm text-subtle dark:text-slate-400">No Test Case results yet.</p>
@endif
