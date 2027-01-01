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
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\Facades\View;
    use Laravolt\Camunda\Dto\Task;
    use Laravolt\Camunda\Http\TaskClient;
    use Laravolt\Platform\Models\User;
    use Laravolt\Tests\AppTestCase;
    use Laravolt\Workflow\Entities\Module;
    use Laravolt\Workflow\WorkflowService;

    class WorkflowAccessTest extends AppTestCase
    {
        private $service;

        protected function setUp(): void
        {
            parent::setUp();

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
            View::creator('*', function ($view): void {
                if (str_contains($view->name(), 'embed-tracking')) {
                    $view->setPath(tap(sys_get_temp_dir().'/empty.blade.php', fn ($path) => file_put_contents($path, 'page {{ json_encode($variables ?? []) }}')));
                }
            });
        }

        public static function tasks(): array
        {
            return [
                'guest, tracker task' => [['processDefinitionId' => 'leave:1:x', 'taskDefinitionKey' => 'revise'], false, true],
                'guest, other task' => [['processDefinitionId' => 'leave:1:x', 'taskDefinitionKey' => 'approve'], false, false],
                'user, free task' => [['processDefinitionId' => 'leave:1:x', 'taskDefinitionKey' => 'approve'], true, true],
                'user, own task' => [['processDefinitionId' => 'leave:1:x', 'taskDefinitionKey' => 'approve', 'assignee' => 'me'], true, true],
                'user, task of somebody else' => [['processDefinitionId' => 'leave:1:x', 'taskDefinitionKey' => 'approve', 'assignee' => 'other'], true, false],
                'user, task of another process' => [['processDefinitionId' => 'payroll:1:x', 'taskDefinitionKey' => 'approve'], true, false],
            ];
        }

        /**
         * @dataProvider tasks
         */
        #[\PHPUnit\Framework\Attributes\DataProvider('tasks')]
        public function test_visitors_submit_only_their_tasks(array $task, bool $signedIn, bool $allowed): void
        {
            if ($signedIn) {
                $user = User::query()->forceCreate(['name' => 'Ana', 'email' => 'a@example.test', 'password' => 'secret']);
                $this->actingAs($user);
                if (($task['assignee'] ?? null) === 'me') {
                    $task['assignee'] = (string) $user->getKey();
                }
            }
            TaskClient::$task = $task;

            $this->put('/workflow/module/leave/tasks/t1');

            $this->assertSame($allowed ? ['t1'] : [], $this->service->submitted);
        }

        public function test_a_tracking_code_opens_only_instances_of_the_module(): void
        {
            $response = $this->get('/workflow/leave/tracker/code');

            $this->assertStringNotContainsString('salary of somebody', $response->getContent());
            $response->assertNotFound();
        }

        public function test_definitions_are_for_signed_in_users(): void
        {
            $response = $this->get('/workflow/definitions/payroll/xml');

            $this->assertStringNotContainsString('payroll expressions', $response->getContent());
            $response->assertRedirect('/login');
        }

        public function test_instances_are_for_signed_in_users(): void
        {
            $this->get('/workflow/module/leave/instances')->assertRedirect('/login');
            $this->post('/workflow/module/leave/instances')->assertRedirect('/login');
        }
    }
}
