<?php

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Back-office : tous les signalements en attente (US-20).
 */
new #[Layout('components.layouts.backoffice')] class extends Component {
    public function rendering(View $view): void
    {
        $view->title('Signalements');
    }
}; ?>

<div class="space-y-6">
  <h1 class="font-display text-[32px] font-bold">Signalements</h1>
  <livewire:backoffice.reports-table />
</div>
