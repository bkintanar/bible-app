<div wire:ignore id="verse-actions" class="shrink-0">
    <section data-verse-toolbar hidden aria-label="Verse actions"
             class="border-t border-gray-200 bg-white px-4 py-2 text-sm text-gray-900 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-100 print:hidden">
        <div class="mx-auto flex max-w-4xl flex-wrap items-center gap-x-2">
            <div class="flex w-full flex-wrap items-center gap-x-2 sm:w-auto">
                <span data-verse-count class="mr-auto font-semibold"></span>
                <button type="button" data-verse-action="remove" class="min-h-11 rounded-md px-2 hover:underline">Remove highlight</button>
                <button type="button" data-verse-action="clear" class="min-h-11 rounded-md px-2 hover:underline">Done</button>
            </div>
            <div role="group" aria-label="Highlight colour" class="flex">
                @foreach(['yellow', 'green', 'blue', 'pink'] as $colour)
                    <button type="button" data-highlight="{{ $colour }}" aria-label="Highlight {{ $colour }}"
                            class="grid size-11 place-items-center rounded-md hover:bg-gray-100 dark:hover:bg-gray-700">
                        <span class="verse-swatch size-5 rounded-full border border-gray-500" data-verse-colour="{{ $colour }}"></span>
                    </button>
                @endforeach
            </div>
            <button type="button" data-verse-action="copy" class="min-h-11 rounded-md px-2 hover:underline">Copy</button>
            <button type="button" data-verse-action="share" class="min-h-11 rounded-md px-2 hover:underline">Share</button>
            <span data-verse-feedback aria-hidden="true"></span>
        </div>
    </section>
    <p data-verse-status class="sr-only" role="status"></p>
</div>
