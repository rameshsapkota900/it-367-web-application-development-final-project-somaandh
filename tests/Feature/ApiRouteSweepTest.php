<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\MachineIssue;
use App\Models\Note;
use App\Models\OperatingHour;
use App\Models\SpecialClosure;
use App\Models\Strike;
use App\Models\StrikeAppeal;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Notifications\BanLifted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Calls EVERY /api route as a guest, a student, a staff member and an admin,
 * with real fixture ids and an empty body, and checks that:
 *  1. no endpoint ever answers 500 (bad or missing input must give 4xx), and
 *  2. who gets in matches the role column of the README endpoint table
 *     (allowed roles never get 401/403; other roles always get 401, 403 or 404).
 */
class ApiRouteSweepTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, User> */
    private array $users = [];

    /** @var array<string, string> route parameter => value */
    private array $params = [];

    protected function setUp(): void
    {
        parent::setUp();

        // The sweep sends hundreds of requests; rate limits are tested elsewhere
        $this->withoutMiddleware(ThrottleRequests::class);

        $this->users = [
            'student' => User::factory()->student()->create(),
            'staff' => User::factory()->staff()->create(),
            'admin' => User::factory()->admin()->create(),
        ];
        $student = $this->users['student'];
        $staffMember = User::factory()->staff()->create();

        $machine = Machine::factory()->washer()->create(['cycle_minutes' => 30, 'status' => 'available']);
        $booking = Booking::factory()->create([
            'student_id' => $student->id,
            'machine_id' => $machine->id,
            'booking_date' => now()->addDays(2)->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '10:30:00',
            'status' => 'confirmed',
        ]);
        $hours = OperatingHour::create(['day_of_week' => 'monday', 'opening_time' => '08:00:00', 'closing_time' => '22:00:00', 'is_closed' => false]);
        $closure = SpecialClosure::factory()->create(['start_day' => now()->addDays(20)->toDateString(), 'end_day' => now()->addDays(21)->toDateString()]);
        $strike = Strike::factory()->create(['user_id' => $student->id, 'booking_id' => $booking->id]);
        $appealStrike = Strike::factory()->create(['user_id' => $student->id]);
        $appeal = StrikeAppeal::factory()->create(['strike_id' => $appealStrike->id, 'user_id' => $student->id]);
        $issue = MachineIssue::factory()->create(['machine_id' => $machine->id, 'reported_by' => $staffMember->id]);
        $waitlist = WaitlistEntry::factory()->create(['user_id' => $student->id]);
        $note = Note::factory()->create(['user_id' => $student->id]);
        $student->notify(new BanLifted);

        $this->params = [
            'machine' => (string) $machine->id,
            'booking' => (string) $booking->id,
            'note' => (string) $note->id,
            'staff' => (string) $staffMember->id,
            'operatingHour' => (string) $hours->id,
            'specialClosure' => (string) $closure->id,
            'strike' => (string) $strike->id,
            'appeal' => (string) $appeal->id,
            'machineIssue' => (string) $issue->id,
            'waitlistEntry' => (string) $waitlist->id,
            'id' => (string) $student->notifications()->first()->id,
            'user_for_staff_routes' => (string) $staffMember->id,
            'user_for_student_routes' => (string) User::factory()->student()->create()->id,
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function actors(): array
    {
        return ['guest' => ['guest'], 'student' => ['student'], 'staff' => ['staff'], 'admin' => ['admin']];
    }

    #[DataProvider('actors')]
    public function test_every_route_answers_without_errors_and_with_the_documented_access(string $actor): void
    {
        $documented = $this->documentedRoles();
        $token = $actor === 'guest' ? null : $this->users[$actor]->createToken('sweep')->plainTextToken;
        $problems = [];
        $count = 0;

        foreach ($this->apiRoutes() as [$method, $uri, $readmeKey]) {
            $this->app['auth']->forgetGuards();

            // Each sign-out call revokes the token, so it gets a fresh one
            if ($token && in_array($uri, ['api/logout', 'api/logout-all'], true)) {
                $token = $this->users[$actor]->createToken('sweep')->plainTextToken;
            }

            $headers = $token ? ['Authorization' => "Bearer {$token}"] : [];
            $response = $this->json($method, $this->fill($uri), [], $headers);
            $status = $response->getStatusCode();
            $count++;

            $label = "{$method} /{$uri} as {$actor} → {$status}";

            if ($status >= 500) {
                $problems[] = "{$label} (server error: ".($response->json('message') ?? 'no message').')';

                continue;
            }

            if (! isset($documented[$readmeKey])) {
                $problems[] = "{$method} /{$uri} is not in the README endpoint table";

                continue;
            }

            [$public, $roles] = $documented[$readmeKey];
            $allowed = $public || ($actor !== 'guest' && in_array($actor, $roles, true));
            $denied = in_array($status, [401, 403, 404], true);

            if ($allowed && in_array($status, [401, 403], true)) {
                $problems[] = "{$label} but the README allows {$actor}";
            } elseif (! $allowed && ! $denied) {
                $problems[] = "{$label} but the README does not allow {$actor}";
            }
        }

        $this->assertGreaterThanOrEqual(83, $count, 'Every API route was called');
        $this->assertSame([], $problems, "Route sweep problems:\n".implode("\n", $problems));
    }

    /**
     * Hostile query strings on every GET route must give 2xx/4xx, never 500.
     */
    #[DataProvider('signedInActors')]
    public function test_hostile_query_parameters_never_cause_server_errors(string $actor): void
    {
        $token = $this->users[$actor]->createToken('fuzz')->plainTextToken;
        $queries = [
            'per_page=-1&page=-1',
            'per_page=abc&page=abc',
            'per_page=100000',
            'booking_date=abc&date=abc&date_from=abc&date_to=abc&month=abc',
            'booking_date=2026-02-30&date=2026-13-01&month=2026-13',
            'sort=;DROP TABLE users&search=%25_%5C%27&status=%27%20OR%201=1',
            'machine_id=abc&user_id=abc&staff_id=abc&student_id=abc&days=abc&days=-5',
            'type=abc&machine_type=abc&state=abc&standing=abc&action=abc&model_type=abc',
            'unread=abc&upcoming=abc&refresh=abc&open=abc',
            'booking_date[]=x&date[]=x&search[]=x&status[]=x&sort[]=x',
        ];
        $problems = [];

        foreach ($this->apiRoutes() as [$method, $uri]) {
            if ($method !== 'GET') {
                continue;
            }

            foreach ($queries as $query) {
                $this->app['auth']->forgetGuards();
                DB::beginTransaction(); // savepoint: one failing request cannot affect the next
                $response = $this->getJson($this->fill($uri).'?'.$query, ['Authorization' => "Bearer {$token}"]);
                DB::rollBack();

                if ($response->getStatusCode() >= 500) {
                    $problems[] = "GET /{$uri}?{$query} as {$actor} → {$response->getStatusCode()}: ".$response->json('message');
                }
            }
        }

        $this->assertSame([], $problems, "Server errors:\n".implode("\n", $problems));
    }

    /**
     * Garbage request bodies on every write route must give 2xx/4xx, never 500.
     */
    #[DataProvider('signedInActors')]
    public function test_garbage_request_bodies_never_cause_server_errors(string $actor): void
    {
        $token = $this->users[$actor]->createToken('fuzz')->plainTextToken;
        $fields = [
            'name', 'email', 'password', 'password_confirmation', 'current_password', 'phone', 'student_id', 'dorm_room', 'employee_id',
            'machine_id', 'booking_date', 'start_time', 'end_time', 'status', 'cancellation_reason',
            'machine_number', 'machine_type', 'capacity_kg', 'price', 'cycle_minutes',
            'closure_name', 'reason', 'type', 'start_day', 'end_day', 'is_recurring', 'opening_time', 'closing_time', 'is_closed',
            'description', 'severity', 'set_maintenance', 'resolution_note', 'days', 'message', 'review_note', 'token',
            'title', 'body', 'is_pinned', 'max_active_bookings', 'start_time_step_minutes', 'no_show_policy_enabled',
        ];
        $variants = [
            'array' => ['x' => ['nested']],
            'negative' => -1,
            'text' => 'abc',
            'impossible date' => '2026-02-30',
            'bad time' => '25:99',
            'huge' => str_repeat('A', 10000),
            'null' => null,
        ];
        $problems = [];

        foreach ($this->apiRoutes() as [$method, $uri]) {
            if ($method === 'GET' || $method === 'DELETE' || in_array($uri, ['api/logout', 'api/logout-all'], true)) {
                continue;
            }

            foreach ($variants as $name => $value) {
                $this->app['auth']->forgetGuards();
                $body = array_fill_keys($fields, $value);
                DB::beginTransaction(); // savepoint: one failing request cannot affect the next
                $response = $this->json($method, $this->fill($uri), $body, ['Authorization' => "Bearer {$token}"]);
                DB::rollBack();

                if ($response->getStatusCode() >= 500) {
                    $problems[] = "{$method} /{$uri} with {$name} values as {$actor} → {$response->getStatusCode()}: ".$response->json('message');
                }
            }
        }

        $this->assertSame([], $problems, "Server errors:\n".implode("\n", $problems));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function signedInActors(): array
    {
        return ['student' => ['student'], 'staff' => ['staff'], 'admin' => ['admin']];
    }

    /**
     * All /api routes, safe calls first and sign-out calls last (they revoke the token).
     *
     * @return list<array{string, string, string}> [method, uri, README key]
     */
    private function apiRoutes(): array
    {
        $order = ['GET' => 0, 'POST' => 1, 'PUT' => 1, 'PATCH' => 1, 'DELETE' => 2];
        $routes = [];

        /** @var RouteDefinition $route */
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/')) {
                continue;
            }

            $methods = array_values(array_diff($route->methods(), ['HEAD']));
            $method = $methods[0];
            $key = (count($methods) === 2 ? 'PUT/PATCH' : $method).' '.preg_replace('/\{[^}]+\}/', '{x}', '/'.$route->uri());
            $weight = $order[$method] + (in_array($route->uri(), ['api/logout', 'api/logout-all'], true) ? 10 : 0);
            $routes[] = [$weight, $method, $route->uri(), $key];
        }

        usort($routes, fn ($a, $b) => [$a[0], $a[2]] <=> [$b[0], $b[2]]);

        return array_map(fn ($r) => [$r[1], $r[2], $r[3]], $routes);
    }

    private function fill(string $uri): string
    {
        $userKey = str_starts_with($uri, 'api/admin/students') ? 'user_for_student_routes' : 'user_for_staff_routes';

        return '/'.preg_replace_callback('/\{(\w+)\}/', fn ($m) => $m[1] === 'user' ? $this->params[$userKey] : $this->params[$m[1]], $uri);
    }

    /**
     * Roles per endpoint from the README table: "—" = public, "any" = every signed-in
     * role, "owner" = the student who owns the record.
     *
     * @return array<string, array{bool, list<string>}>
     */
    private function documentedRoles(): array
    {
        $readme = file_get_contents(base_path('README.md'));
        preg_match_all('/^\| (GET|POST|PUT|PATCH|DELETE|PUT\/PATCH) \| `(\/api\/[^`]+)` \| (Yes|No) \| ([^|]+) \|/m', $readme, $rows, PREG_SET_ORDER);

        $map = [];
        foreach ($rows as [, $method, $path, $auth, $roleText]) {
            $roles = array_map('trim', explode(',', trim($roleText)));
            $expanded = [];

            foreach ($roles as $role) {
                $expanded = array_merge($expanded, match ($role) {
                    'any' => ['student', 'staff', 'admin'],
                    'owner' => ['student'],
                    default => [$role],
                });
            }

            $map[$method.' '.preg_replace('/\{[^}]+\}/', '{x}', $path)] = [$auth === 'No', array_values(array_unique($expanded))];
        }

        return $map;
    }
}
