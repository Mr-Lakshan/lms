<?php

namespace Tests\Feature\Security;

use App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Tests\Feature\Lms\CreatesLmsData;
use Tests\TestCase;

/**
 * Phase 15 security suite: walks every route in the app.
 *  - every page is behind sign-in unless it is on the public list
 *  - each role is turned away from the other roles' areas
 *  - a user of one school can never open or change another school's records
 */
class AccessControlTest extends TestCase
{
    use RefreshDatabase, CreatesLmsData, WalksRoutes;

    private const ROLES = ['super_admin', 'org_admin', 'teacher', 'student'];

    private const DASHBOARDS = ['super_admin' => 'superadmin.dashboard', 'org_admin' => 'admin.dashboard', 'teacher' => 'teacher.dashboard', 'student' => 'student.dashboard'];

    public function test_every_private_route_needs_sign_in_and_a_role(): void
    {
        $problems = [];
        foreach ($this->routes() as $route) {
            $name = $route->getName() ?? $route->uri();
            $mw = $route->gatherMiddleware();
            if ($this->isPublic($route)) {
                continue;
            }
            if (! in_array('auth', $mw, true)) {
                $problems[] = "{$name}: no sign-in required";
            }
            $roles = $this->roles($route);
            $prefix = explode('.', $name)[0];
            $expected = ['superadmin' => [['super_admin']], 'student' => [['student']], 'teacher' => [['teacher']], 'admin' => [['org_admin'], ['org_admin', 'teacher']]][$prefix] ?? null;
            if ($expected && ! in_array($roles, $expected, true)) {
                $problems[] = "{$name}: roles " . json_encode($roles);
            }
        }
        $this->assertSame([], $problems);
    }

    public function test_guests_are_sent_to_sign_in_everywhere(): void
    {
        [$params] = $this->seedSchool();
        $checked = 0;
        foreach ($this->routes() as $route) {
            if ($this->isPublic($route) || ! $url = $this->url($route, $params)) {
                continue;
            }
            $res = $this->call($route->methods()[0], $url);
            $this->assertTrue($res->isRedirect(route('login')) || in_array($res->status(), [401, 403, 404, 405], true), "Guest reached {$route->getName()} ({$res->status()})");
            $checked++;
        }
        $this->assertGreaterThan(200, $checked);
    }

    public function test_each_role_is_turned_away_from_other_roles_areas(): void
    {
        [$params, $users] = $this->seedSchool();
        $checked = 0;
        foreach ($this->routes() as $route) {
            if (! ($allowed = $this->roles($route)) || ! $url = $this->url($route, $params)) {
                continue;
            }
            foreach (array_diff(self::ROLES, $allowed) as $role) {
                $res = $this->actingAs($users[$role])->call($route->methods()[0], $url);
                $this->assertTrue(
                    $res->isRedirect(route(self::DASHBOARDS[$role])) || in_array($res->status(), [403, 404], true),
                    "{$role} was not turned away from {$route->getName()} ({$res->status()})"
                );
                $checked++;
            }
        }
        $this->assertGreaterThan(300, $checked);
    }

    public function test_one_school_cannot_open_or_change_another_schools_records(): void
    {
        [$params] = $this->seedSchool('School A');
        [, $intruders] = $this->seedSchool('School B', withRecords: false);

        // Make the intruding teacher able to do everything a teacher can, so only school checks stop them.
        $role = Models\StaffRole::create(['organization_id' => $intruders['teacher']->organization_id, 'name' => 'All', 'permissions' => array_keys(\App\Support\StaffPermissions::PERMISSIONS)]);
        $intruders['teacher']->forceFill(['staff_role_id' => $role->id])->save();

        $leaks = [];
        $checked = 0;
        foreach ($this->routes() as $route) {
            $allowed = array_intersect($this->roles($route) ?? [], ['org_admin', 'teacher', 'student']);
            $models = $this->boundModels($route, $params);
            if (! $allowed || ! $models || ! $url = $this->url($route, $params)) {
                continue;
            }
            $method = $route->methods()[0];
            foreach ($allowed as $role) {
                $before = array_map(fn (Model $m) => $m->fresh()?->getAttributes(), $models);
                $res = $this->actingAs($intruders[$role])->call($method, $url, $this->payloadFor($route));
                $after = array_map(fn (Model $m) => $m->fresh()?->getAttributes(), $models);

                if ($method === 'GET' && $res->isOk()) {
                    $leaks[] = "{$role} opened {$route->getName()}";
                }
                if ($before != $after) {
                    $leaks[] = "{$role} changed a record through {$route->getName()}";
                }
                $checked++;
            }
        }
        // Nothing may have been created for the intruders in the other school's courses either
        // (enrollments, payments, lesson progress, quiz attempts, posts...).
        $ids = collect($intruders)->except('super_admin')->pluck('id');
        foreach (\Illuminate\Support\Facades\Schema::getTableListing() as $table) {
            $table = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;
            if (in_array($table, ['activity_logs', 'sessions'], true) || ! \Illuminate\Support\Facades\Schema::hasColumn($table, 'user_id')) {
                continue;
            }
            $count = \Illuminate\Support\Facades\DB::table($table)->whereIn('user_id', $ids)->count();
            if ($count) {
                $leaks[] = "{$count} row(s) for an intruder in {$table}";
            }
        }

        $this->assertSame([], $leaks);
        $this->assertGreaterThan(80, $checked);
    }
}
