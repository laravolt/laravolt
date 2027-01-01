<?php

namespace Laravolt\Ui;

use Livewire\Attributes\Locked;
use Livewire\Component;

class ModalBag extends Component
{
    #[Locked]
    public ?string $activeModal;

    #[Locked]
    public array $modals = [];

    protected $listeners = ['openModal'];

    public function openModal($modal): void
    {
        // The name comes from the browser.
        abort_unless(in_array($modal, (array) config('laravolt.ui.modals', []), true), 403);

        $id = $modal.'-'.md5($modal);

        $this->modals[$id] = [
            'name' => $modal,
        ];

        $this->activeModal = $id;

        $this->emit('activeModalChanged', $id);
    }

    public function render()
    {
        return view('laravolt::ui-component.modal.modal-bag');
    }
}
