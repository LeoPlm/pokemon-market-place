{{-- Logo du site (pictogramme + nom) : header public, footer, pages d'authentification --}}
<span {{ $attributes->class('inline-flex items-center gap-2 font-display text-lg font-bold text-brand') }}>
  <x-app-logo-icon class="size-7 fill-current" />
  <span>{{ config('app.name') }}</span>
</span>
