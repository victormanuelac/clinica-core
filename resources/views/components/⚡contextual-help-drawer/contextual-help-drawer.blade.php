<div class="px-2">
    <button
        type="button"
        wire:click="openDrawer"
        class="flex w-full items-center justify-between rounded-[6px] border-2 border-stark-dark bg-stark-surface2 px-3 py-2 text-left text-xs font-semibold text-stark-dark shadow-brutal-sm hover:bg-stark-surface"
    >
        <span>Ayuda de esta pantalla</span>
        <span class="font-mono text-[11px] text-stark-muted">?</span>
    </button>

    @if ($open)
        <div class="fixed inset-0 z-50 flex justify-end bg-stark-dark/40">
            <aside class="flex h-full w-full max-w-md flex-col border-s-[2.5px] border-stark-dark bg-stark-surface p-5 shadow-brutal-lg">
                <div class="flex items-center justify-between border-b-2 border-stark-dark pb-3">
                    <div>
                        <h2 class="font-display text-lg font-bold text-stark-dark">Ayuda contextual</h2>
                        <p class="text-xs text-stark-muted">Guías filtradas por tu rol y plan contratado.</p>
                    </div>
                    <button
                        type="button"
                        wire:click="closeDrawer"
                        class="rounded-[6px] border-2 border-stark-dark bg-stark-surface2 px-2.5 py-1 text-xs font-bold text-stark-dark"
                    >
                        Cerrar
                    </button>
                </div>

                <div class="mt-4 flex-1 overflow-y-auto pr-1">
                    @if ($this->activeArticle)
                        @php($art = $this->activeArticle)
                        <button
                            type="button"
                            wire:click="$set('activeArticleId', null)"
                            class="mb-3 text-xs font-semibold text-stark-dark underline"
                        >
                            Volver a la lista de guías
                        </button>
                        <div class="rounded-[6px] border-2 border-stark-dark bg-stark-bg p-4">
                            <span class="rounded-xs border border-stark-dark bg-stark-surface px-2 py-0.5 text-[11px] font-semibold text-stark-dark">
                                {{ $art->kind->label() }} ({{ $art->estimated_minutes }} min)
                            </span>
                            <h3 class="mt-2 font-display text-base font-bold text-stark-dark">{{ $art->title }}</h3>
                            <p class="mt-3 whitespace-pre-line text-sm text-stark-text">{{ $art->content_markdown }}</p>
                            @if ($art->video_url)
                                <a
                                    href="{{ $art->video_url }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="mt-3 inline-flex rounded-[6px] border-2 border-stark-dark bg-stark-dark px-3 py-1.5 text-xs font-semibold text-stark-surface"
                                >
                                    Abrir micro-video
                                </a>
                            @endif
                        </div>
                    @else
                        <div class="flex flex-col gap-2.5">
                            @forelse ($this->articles as $article)
                                <button
                                    type="button"
                                    wire:key="ctx-help-{{ $article->id }}"
                                    wire:click="selectArticle({{ $article->id }})"
                                    class="w-full rounded-[6px] border-2 border-stark-border bg-stark-bg p-3 text-left hover:border-stark-dark"
                                >
                                    <div class="flex items-center justify-between gap-2 text-[11px]">
                                        <span class="font-semibold text-stark-dark">{{ $article->kind->label() }}</span>
                                        <span class="font-mono text-stark-muted">{{ $article->estimated_minutes }} min</span>
                                    </div>
                                    <p class="mt-1 font-display text-sm font-bold text-stark-dark">{{ $article->title }}</p>
                                    @if ($article->summary)
                                        <p class="mt-1 text-xs text-stark-muted">{{ $article->summary }}</p>
                                    @endif
                                </button>
                            @empty
                                <p class="text-sm text-stark-muted">No hay guías publicadas para esta pantalla todavía.</p>
                            @endforelse
                        </div>
                    @endif
                </div>

                <div class="mt-4 flex flex-col gap-2 border-t-2 border-stark-border pt-3">
                    <a
                        href="{{ route('support.index', ['report' => 1, 'from_route' => $currentRoute]) }}"
                        wire:navigate
                        class="w-full rounded-[6px] border-2 border-stark-dark bg-stark-dark px-3.5 py-2 text-center text-xs font-semibold text-stark-surface shadow-brutal-sm"
                    >
                        Reportar problema en esta pantalla
                    </a>
                    <p class="text-[11px] text-stark-muted">
                        Nunca incluyas cédulas ni historias clínicas de pacientes (Ley 1581).
                    </p>
                </div>
            </aside>
        </div>
    @endif
</div>
