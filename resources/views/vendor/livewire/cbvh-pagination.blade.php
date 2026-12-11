@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pagination Navigation" class="flex flex-wrap items-center justify-between gap-3 w-full">
        <div class="text-xs text-[#7C6A60] dark:text-[#BBA79D]">
            Showing
            <span class="font-bold text-[#2C211C] dark:text-[#F5EDE7]">{{ $paginator->firstItem() ?? 0 }}</span>
            to
            <span class="font-bold text-[#2C211C] dark:text-[#F5EDE7]">{{ $paginator->lastItem() ?? 0 }}</span>
            of
            <span class="font-bold text-[#2C211C] dark:text-[#F5EDE7]">{{ $paginator->total() }}</span>
            results
        </div>

        <div class="inline-flex items-center gap-1">
            {{-- Previous Page Link --}}
            @if ($paginator->onFirstPage())
                <span aria-disabled="true" aria-label="Previous"
                      class="w-8 h-8 rounded-xl border border-[#E8DDD6] dark:border-[#3D2F29] bg-[#FAF6F3]/60 dark:bg-[#1E1715]/60 text-[#7C6A60]/40 flex items-center justify-center text-xs font-bold cursor-not-allowed">
                    &lsaquo;
                </span>
            @else
                <button type="button"
                        wire:click="previousPage('{{ $paginator->getPageName() }}')"
                        wire:loading.attr="disabled"
                        rel="prev"
                        aria-label="Previous"
                        class="w-8 h-8 rounded-xl border border-[#E8DDD6] dark:border-[#3D2F29] bg-white dark:bg-[#241C19] text-[#2C211C] dark:text-[#F5EDE7] hover:border-[#9E6B55] hover:bg-[#FAF6F3] flex items-center justify-center text-xs font-bold cursor-pointer transition">
                    &lsaquo;
                </button>
            @endif

            {{-- Pagination Elements --}}
            @foreach ($elements as $element)
                @if (is_string($element))
                    <span aria-disabled="true" class="px-1.5 text-xs font-bold text-[#7C6A60]">{{ $element }}</span>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        @if ($page == $paginator->currentPage())
                            <span aria-current="page"
                                  class="min-w-8 h-8 px-2.5 rounded-xl bg-[#2C211C] dark:bg-[#9E6B55] text-white border border-[#2C211C] dark:border-[#9E6B55] shadow-xs flex items-center justify-center text-xs font-black">
                                {{ $page }}
                            </span>
                        @else
                            <button type="button"
                                    wire:click="gotoPage({{ $page }}, '{{ $paginator->getPageName() }}')"
                                    wire:loading.attr="disabled"
                                    aria-label="Go to page {{ $page }}"
                                    class="min-w-8 h-8 px-2.5 rounded-xl border border-[#E8DDD6] dark:border-[#3D2F29] bg-white dark:bg-[#241C19] text-[#2C211C] dark:text-[#F5EDE7] hover:border-[#9E6B55] hover:bg-[#FAF6F3] flex items-center justify-center text-xs font-semibold cursor-pointer transition">
                                {{ $page }}
                            </button>
                        @endif
                    @endforeach
                @endif
            @endforeach

            {{-- Next Page Link --}}
            @if ($paginator->hasMorePages())
                <button type="button"
                        wire:click="nextPage('{{ $paginator->getPageName() }}')"
                        wire:loading.attr="disabled"
                        rel="next"
                        aria-label="Next"
                        class="w-8 h-8 rounded-xl border border-[#E8DDD6] dark:border-[#3D2F29] bg-white dark:bg-[#241C19] text-[#2C211C] dark:text-[#F5EDE7] hover:border-[#9E6B55] hover:bg-[#FAF6F3] flex items-center justify-center text-xs font-bold cursor-pointer transition">
                    &rsaquo;
                </button>
            @else
                <span aria-disabled="true" aria-label="Next"
                      class="w-8 h-8 rounded-xl border border-[#E8DDD6] dark:border-[#3D2F29] bg-[#FAF6F3]/60 dark:bg-[#1E1715]/60 text-[#7C6A60]/40 flex items-center justify-center text-xs font-bold cursor-not-allowed">
                    &rsaquo;
                </span>
            @endif
        </div>
    </nav>
@endif
