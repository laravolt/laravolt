<?php

declare(strict_types=1);

namespace Laravolt\Workflow;

use Laravolt\Support\Base\BaseServiceProvider;
use Laravolt\Workflow\Commands\WorkflowCheckCommand;
use Laravolt\Workflow\Livewire\DefinitionTable;
use Laravolt\Workflow\Livewire\ProcessInstancesTable;
use Livewire\Livewire;

class WorkflowServiceProvider extends BaseServiceProvider
{
    public function boot()
    {
        parent::boot();
        Livewire::component('laravolt::definition-table', DefinitionTable::class);
        Livewire::component('laravolt::instances-table', ProcessInstancesTable::class);

        // Livewire 4 does not look up registered names with a namespace.
        Livewire::resolveMissingComponent(fn ($name) => match ($name) {
            'laravolt::definition-table' => DefinitionTable::class,
            'laravolt::instances-table' => ProcessInstancesTable::class,
            default => null,
        });

        $this->commands(WorkflowCheckCommand::class);
    }

    public function getIdentifier()
    {
        return 'workflow';
    }
}
