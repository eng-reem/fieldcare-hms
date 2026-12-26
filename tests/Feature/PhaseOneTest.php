<?php

use App\Models\AuditLog;
use App\Models\Patient;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    $this->as = fn (string $who) => $this->actingAs(User::where('email', "$who@fieldcare.example")->firstOrFail());
});

it('requires sign-in and shows the login page in both languages', function () {
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/login')->assertOk()->assertSee('dir="ltr"', false)->assertHeader('X-Frame-Options', 'DENY');
    $this->post('/locale', ['locale' => 'ar']);
    $this->get('/login')->assertSee('<html lang="ar" dir="rtl">', false)->assertSee('تسجيل الدخول');
});

it('signs in active users only and records it', function () {
    $user = User::factory()->create();
    $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    expect(AuditLog::where('action', 'login')->where('user_id', $user->id)->count())->toBe(1);

    $user->update(['is_active' => false]);
    app('auth')->forgetGuards(); // a new request loads the user again
    $this->get('/dashboard')->assertRedirect('/login');
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('blocks a user without a role', function () {
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertForbidden();
});

it('limits sign-in attempts', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => 'admin@fieldcare.example', 'password' => 'wrong']);
    }
    $this->post('/login', ['email' => 'admin@fieldcare.example', 'password' => 'wrong']);
    expect(session('errors')->first('email'))->toContain('Too many');
});

it('shows each role its own menu', function (string $who, array $sees, array $hidden) {
    $page = ($this->as)($who)->get('/dashboard')->assertOk();
    foreach ($sees as $key) {
        $page->assertSee('</i>'.e(__("ui.nav.$key")), false);
    }
    foreach ($hidden as $key) {
        $page->assertDontSee('</i>'.e(__("ui.nav.$key")), false);
    }
})->with([
    ['admin', ['patients', 'quality', 'audit', 'users'], []],
    ['officer.city', ['patients', 'quality', 'audit'], ['users']],
    ['operator.north', ['patients', 'quality', 'imports'], ['audit', 'users']],
    ['medical.north', ['patients', 'laboratory'], ['quality', 'imports', 'audit', 'users']],
    ['meal', ['diagnoses', 'reports'], ['patients', 'visits', 'laboratory', 'quality', 'audit', 'users']],
]);

it('never shows patient names to the MEAL officer', function () {
    $names = ($this->as)('admin')->get('/dashboard')->assertOk()->viewData('recentPatients')->pluck('name_en');
    $page = ($this->as)('meal')->get('/dashboard')->assertOk();
    $names->each(fn ($n) => $page->assertDontSee($n));
});

it('limits facility staff to their own facility, even through the filter', function () {
    $north = DB::table('facilities')->where('code', 'HM-NG')->value('id');
    $city = DB::table('facilities')->where('code', 'HM-GC')->value('id');
    $cards = fn ($who, $query = '') => ($this->as)($who)->get("/dashboard?from=&to=$query")->viewData('cards');

    $own = Patient::where('facility_id', $north)->count();
    expect($cards('operator.north')['registered'])->toBe($own)
        ->and($cards('operator.north', "&facility=$city")['registered'])->toBeLessThanOrEqual($own)
        ->and($cards('admin')['registered'])->toBe(160)
        ->and($cards('admin', "&facility=$north")['registered'])->toBe($own);

    $user = User::where('email', 'operator.north@fieldcare.example')->first();
    expect(Visit::visibleTo($user)->where('facility_id', '!=', $north)->count())->toBe(0);
    $shared = Patient::where('facility_id', '!=', $north)->whereHas('visits', fn ($q) => $q->where('facility_id', $north))->first();
    expect($shared)->not->toBeNull()->and(Patient::visibleTo($user)->whereKey($shared->id)->exists())->toBeTrue();

    $user->update(['facility_id' => null]);
    expect(Patient::visibleTo($user->fresh())->count())->toBe(0);
});

it('counts visits, patients served and age as defined', function () {
    DB::table('visits')->update(['deleted_at' => now()]);
    DB::table('patients')->update(['deleted_at' => now()]);
    [$facility, $department] = [DB::table('departments')->value('facility_id'), DB::table('departments')->value('id')];
    $patient = fn ($no, $dob) => Patient::create(['patient_no' => $no, 'mrn' => $no, 'name_en' => $no, 'gender' => 'female', 'governorate' => 'gaza', 'date_of_birth' => $dob, 'registration_date' => '2026-01-01', 'facility_id' => $facility]);
    $visit = fn ($no, $p, $date, $status = 'completed') => Visit::create(['visit_no' => $no, 'patient_id' => $p->id, 'visit_date' => $date, 'facility_id' => $facility, 'department_id' => $department, 'visit_type' => 'new', 'status' => $status]);
    $old = $patient('T1', '2021-03-10');
    $new = $patient('T2', null);
    $visit('T-1', $old, '2026-01-05');
    $visit('T-2', $old, '2026-03-09');            // still 4 years old
    $visit('T-3', $old, '2026-03-10', 'open');    // 5th birthday
    $visit('T-4', $new, '2026-03-12');
    $visit('T-5', $new, '2026-03-13', 'cancelled');
    $visit('T-6', $new, null);

    $get = fn ($q) => ($this->as)('admin')->get("/dashboard?$q")->viewData('cards');
    $march = $get('from=2026-03-01&to=2026-03-31');
    expect(Arr::only($march, ['visits', 'consultations', 'served', 'returning', 'registered']))
        ->toBe(['registered' => 0, 'visits' => 3, 'consultations' => 2, 'served' => 2, 'returning' => 1]);
    expect($get('from=2026-03-01&to=2026-03-31&age_group=0-4')['visits'])->toBe(1)
        ->and($get('from=2026-03-01&to=2026-03-31&age_group=5-14')['visits'])->toBe(1)
        ->and($get('from=2026-01-01&to=2026-01-31')['incomplete'])->toBe(1)
        ->and($get('from=&to=')['returning'])->toBeNull();
});

it('explains an invalid filter instead of failing', function () {
    ($this->as)('admin')->get('/dashboard?from=2026-05-01&to=2026-01-01')->assertOk()->assertSee('role="alert"', false);
    ($this->as)('admin')->get('/dashboard?gender=x&from[]=1')->assertOk()->assertSee('role="alert"', false);
});

it('has the same texts in both languages', function () {
    $keys = fn ($l) => array_keys(Arr::dot(require lang_path("$l/ui.php")));
    expect($keys('ar'))->toBe($keys('en'));
    foreach (User::all() as $user) {
        $user->update(['locale' => 'ar']);
        $this->actingAs($user->fresh())->get('/dashboard')->assertOk()->assertSee('dir="rtl"', false)->assertDontSee('ui.');
    }
});

it('keeps audit entries unchangeable', function () {
    AuditLog::record('test');
    AuditLog::first()->update(['action' => 'x']);
})->throws(LogicException::class);

it('shows error pages in the language of the reader, with the security headers', function () {
    $meal = User::firstWhere('email', 'meal@fieldcare.example');
    $clerk = User::firstWhere('email', 'operator.north@fieldcare.example');
    foreach ([[$meal, '/patients', 403], [$clerk, '/patients/FC-999999', 404], [$clerk, '/no-such-page', 404]] as [$user, $url, $status]) {
        foreach (['ar' => 'rtl', 'en' => 'ltr'] as $locale => $dir) {
            $user->update(['locale' => $locale]);
            $this->actingAs($user->fresh())->get($url)->assertStatus($status)->assertSee("dir=\"$dir\"", false)
                ->assertSee(trans("ui.errors.$status.0", [], $locale))->assertSee(trans('ui.errors.home', [], $locale))
                ->assertHeader('X-Frame-Options', 'DENY')->assertHeader('Content-Security-Policy');
        }
    }
});

it('shows no patient numbers on the dashboard without access to patients', function () {
    ($this->as)('meal')->get('/dashboard')->assertOk()->assertDontSee(__('ui.recent_patients'))->assertDontSee('FC-0');
    ($this->as)('admin')->get('/dashboard')->assertOk()->assertSee(__('ui.recent_patients'))->assertSee('FC-0');
});
