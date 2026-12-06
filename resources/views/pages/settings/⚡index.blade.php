<?php

use Livewire\Component;

new class extends Component {
    public function render()
    {
        return $this->view()
            ->layout('layouts::settings', ['wideCurrent' => 'account'])
            ->title(__('Settings'));
    }
};
?>

<div>
    {{-- The sheet beside the menu on a wide screen (the CSS hides it on a narrow one). --}}
    <livewire:pages::settings.account />
</div>
