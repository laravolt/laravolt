<?php

declare(strict_types=1);

namespace Spatie\DataTransferObject {
    // laravolt/camunda is optional and not installed here, so its few classes are replaced below.
    if (! class_exists(DataTransferObject::class)) {
        abstract class DataTransferObject
        {
            public function __construct(array $values)
            {
                foreach ($values as $name => $value) {
                    $this->{$name} = $value;
                }
            }
        }
    }
}

namespace Laravolt\Camunda\Dto {
    if (! class_exists(Task::class)) {
        class Task extends \Spatie\DataTransferObject\DataTransferObject
        {
            public string $id;

            public string $processInstanceId = 'instance';

            public string $processDefinitionId;

            public string $taskDefinitionKey;

            public ?string $assignee = null;
        }
        class ProcessInstanceHistory extends \Spatie\DataTransferObject\DataTransferObject
        {
            public string $id;

            public string $processDefinitionId;

            public string $processDefinitionKey;

            public string $state = 'ACTIVE';
        }
    }
}

namespace Laravolt\Camunda\Exceptions {
    if (! class_exists(ObjectNotFoundException::class)) {
        class ObjectNotFoundException extends \Exception {}
    }
}

namespace Laravolt\Camunda\Http {
    use Laravolt\Camunda\Dto\ProcessInstanceHistory;
    use Laravolt\Camunda\Dto\Task;

    if (! class_exists(TaskClient::class)) {
        class TaskClient
        {
            public static array $task = [];

            public static function find(string $id): Task
            {
                return new Task(['id' => $id] + self::$task);
            }

            public static function getByProcessInstanceId(string $id): array
            {
                return [];
            }
        }
        class TaskHistoryClient extends TaskClient {}
        class ProcessInstanceHistoryClient
        {
            public static function find(string $id): ProcessInstanceHistory
            {
                return new ProcessInstanceHistory(['id' => $id, 'processDefinitionId' => 'payroll:1:x', 'processDefinitionKey' => 'payroll']);
            }

            public static function variables(string $id): array
            {
                return ['salary' => (object) ['value' => 'salary of somebody']];
            }
        }
        class ProcessDefinitionClient
        {
            public static function xml(string $id): string
            {
                return '<definitions>payroll expressions</definitions>';
            }
        }
    }
}

namespace Laravolt\Tests\Feature\Platform {
    use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\Facades\View;
    use Laravolt\Camunda\Dto\Task;
    use Laravolt\Camunda\Http\TaskClient;
    use Laravolt\Platform\Models\User;
    use Laravolt\Workflow\Entities\Module;
    use Laravolt\Workflow\WorkflowService;

    beforeEach(function (): void {
        config([
            'laravolt.workflow.routes' => ['middleware' => ['web', 'auth'], 'prefix' => 'workflow'],
            'laravolt.workflow-modules.leave' => [
                'process_definition_key' => 'leave', 'name' => 'Leave', 'tracker_variables' => ['salary'], 'tracker_tasks' => ['revise'],
                'tasks' => ['start' => ['form_schema' => ['salary' => ['type' => 'text']]], 'approve' => ['form_schema' => []], 'revise' => ['form_schema' => []]],
            ],
        ]);
        Route::get('/login', fn () => 'login')->name('login');
        require __DIR__.'/../../../packages/workflow/routes/web.php';
        Route::getRoutes()->refreshNameLookups();
        $this->artisan('migrate', ['--path' => dirname(__DIR__, 3).'/packages/workflow/database/migrations', '--realpath' => true])->run();
        $this->withoutMiddleware([VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);

        $this->service = new class extends WorkflowService
        {
            public array $submitted = [];

            public function submitTask(Module $module, Task $task, array $data)
            {
                $this->submitted[] = $task->id;
            }
        };
        app()->instance(WorkflowService::class, $this->service);

        // The pages themselves need the camunda package; their data is what matters here.
        $this->shown = new \ArrayObject;
        View::creator('*', function ($view): void {
            if (str_contains($view->name(), 'embed-tracking')) {
                $this->shown->append($view->getData());
                $view->setPath(tap(sys_get_temp_dir().'/empty.blade.php', fn ($path) => file_put_contents($path, 'page {{ json_encode($variables ?? []) }}')));
            }
        });
    });

    it('submits only the tasks that the visitor may submit', function (array $task, ?string $user, bool $allowed): void {
        TaskClient::$task = $task;
        if ($user) {
            $this->actingAs(User::query()->forceCreate(['id' => 1, 'name' => $user, 'email' => 'a@example.test', 'password' => 'secret']));
        }

        $this->put('/workflow/module/leave/tasks/t1');

        expect($this->service->submitted)->toBe($allowed ? ['t1'] : []);
    })->with([
        'guest, tracker task' => [['processDefinitionId' => 'leave:1:x', 'taskDefinitionKey' => 'revise'], null, true],
        'guest, other task' => [['processDefinitionId' => 'leave:1:x', 'taskDefinitionKey' => 'approve'], null, false],
        'user, free task' => [['processDefinitionId' => 'leave:1:x', 'taskDefinitionKey' => 'approve'], 'Ana', true],
        'user, own task' => [['processDefinitionId' => 'leave:1:x', 'taskDefinitionKey' => 'approve', 'assignee' => '1'], 'Ana', true],
        'user, task of somebody else' => [['processDefinitionId' => 'leave:1:x', 'taskDefinitionKey' => 'approve', 'assignee' => '2'], 'Ana', false],
        'user, task of another process' => [['processDefinitionId' => 'payroll:1:x', 'taskDefinitionKey' => 'approve'], 'Ana', false],
    ]);

    it('tracks only instances of the module', function (): void {
        expect($this->get('/workflow/leave/tracker/code')->getContent())->not->toContain('salary of somebody');
    });

    it('shows process definitions to signed-in users only', function (): void {
        expect($this->get('/workflow/definitions/payroll/xml')->getContent())->not->toContain('payroll expressions');
    });
}
