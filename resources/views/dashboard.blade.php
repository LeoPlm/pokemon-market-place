<x-layouts.app>
  <div class="flex h-full w-full flex-1 flex-col gap-4 rounded-xl">
    @if (session('status'))
      <div
        class="rounded-lg bg-green-50 px-4 py-3 text-sm font-medium text-green-700 dark:bg-green-900/30 dark:text-green-300">
        {{ session('status') }}
      </div>
    @endif

    <div class="grid auto-rows-min gap-4 md:grid-cols-3">
      <div class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700">
        <x-placeholder-pattern class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
      </div>
      <div class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700">
        <x-placeholder-pattern class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
      </div>
      <div class="relative aspect-video overflow-hidden rounded-xl border border-neutral-200 dark:border-neutral-700">
        <x-placeholder-pattern class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
      </div>
    </div>
    <div class="relative h-full flex-1 rounded-xl border border-neutral-200 dark:border-neutral-700">
      <x-placeholder-pattern class="absolute inset-0 size-full stroke-gray-900/20 dark:stroke-neutral-100/20" />
    </div>
  </div>
</x-layouts.app>
