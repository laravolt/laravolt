<?php

namespace Laravolt\Ui;

use Livewire\Component;

class ModalBag extends Component
{
    public ?string $activeModal;

    public array $modals = [];

    protected $listeners = ['openModal'];

    /**
     * Set by openModal() only; the browser cannot change them.
     */
    public function updating($name): void
    {
        abort(403);
    }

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
