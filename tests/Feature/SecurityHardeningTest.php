<?php

namespace Tests\Feature;

use App\Models\EntryHeader;
use App\Models\Form;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Question;
use App\Models\QuestionCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    private Location $locationA;
    private Location $locationB;
    private Form $form;
    private Question $question;
    private Question $otherFormQuestion;
    private int $surahId;

    protected function setUp(): void
    {
        parent::setUp();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::create(['name' => 'evaluation-create', 'guard_name' => 'web']);

        $this->locationA = Location::create(['name' => 'Lokasi A']);
        $this->locationB = Location::create(['name' => 'Lokasi B']);

        $this->surahId = DB::table('surahs')->insertGetId([
            'name' => 'الفاتحة',
            'name_latin' => 'Al-Fatihah',
            'ayah_count' => 7,
        ]);

        [$this->form, $this->question] = $this->makeForm('tahsin-tilawah', 'Tahsin Tilawah');
        [, $this->otherFormQuestion] = $this->makeForm('form-lain', 'Form Lain');
    }

    private function makeForm(string $code, string $name): array
    {
        $form = Form::create(['form_code' => $code, 'name' => $name]);
        $category = QuestionCategory::forceCreate(['form_id' => $form->id, 'name' => 'Makharij', 'order' => 1]);
        $question = Question::create([
            'form_id' => $form->id,
            'category_id' => $category->id,
            'name' => 'Kesalahan huruf',
            'order' => 1,
        ]);

        return [$form, $question];
    }

    private function makeUser(array $locationIds, bool $active = true, bool $evaluator = false): User
    {
        $user = User::create([
            'name' => 'User ' . uniqid(),
            'email' => uniqid() . '@example.test',
            'password' => Hash::make('password123'),
            'location_id' => json_encode($locationIds),
        ]);
        $user->forceFill(['is_active' => $active])->save();

        if ($evaluator) {
            $user->givePermissionTo('evaluation-create');
        }

        return $user;
    }

    private function validPayload(User $participant, array $overrides = []): array
    {
        return array_merge([
            'form_id' => $this->form->id,
            'user_id' => $participant->id,
            'surah_id' => $this->surahId,
            'page' => 1,
            'verse_start' => 1,
            'verse_end' => 7,
            'entry_date' => '2026-12-30',
            'counts' => [$this->question->id => 2],
            'kelas' => 'idadi',
            'nilai' => 'lulus',
        ], $overrides);
    }

    // --- Registrasi & login ---

    public function test_public_registration_is_disabled(): void
    {
        $this->post('/register', [
            'name' => 'Penyusup',
            'email' => 'penyusup@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['email' => 'penyusup@example.test']);
    }

    public function test_inactive_user_cannot_login_on_web(): void
    {
        $user = $this->makeUser([$this->locationA->id], active: false);

        $this->post('/login', ['email' => $user->email, 'password' => 'password123']);

        $this->assertGuest();
    }

    public function test_active_user_can_login_on_web(): void
    {
        $user = $this->makeUser([$this->locationA->id]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password123']);

        $this->assertAuthenticatedAs($user);
    }

    public function test_api_signin_with_wrong_password_returns_422_not_500(): void
    {
        $user = $this->makeUser([$this->locationA->id]);

        $this->postJson('/api/v1/auth/signin', [
            'email' => $user->email,
            'password' => 'salah-password',
            'access_token_type' => 'test',
        ])->assertStatus(422);
    }

    public function test_api_signin_rejects_inactive_user(): void
    {
        $user = $this->makeUser([$this->locationA->id], active: false);

        $this->postJson('/api/v1/auth/signin', [
            'email' => $user->email,
            'password' => 'password123',
            'access_token_type' => 'test',
        ])->assertStatus(422);
    }

    // --- Form entry ---

    public function test_form_entry_create_requires_permission(): void
    {
        $user = $this->makeUser([$this->locationA->id]);

        $this->actingAs($user)->get('/forms/tahsin-tilawah/create')->assertForbidden();
    }

    public function test_form_entry_store_requires_permission(): void
    {
        $user = $this->makeUser([$this->locationA->id]);
        $participant = $this->makeUser([$this->locationA->id]);

        $this->actingAs($user)
            ->postJson('/forms/tahsin-tilawah/store', $this->validPayload($participant))
            ->assertForbidden();

        $this->assertDatabaseCount('entry_headers', 0);
    }

    public function test_get_store_alias_is_removed(): void
    {
        $evaluator = $this->makeUser([$this->locationA->id], evaluator: true);

        $this->actingAs($evaluator)->get('/forms/tahsin-tilawah/store')->assertStatus(405);
    }

    public function test_evaluator_can_store_entry_and_form_id_comes_from_url(): void
    {
        $evaluator = $this->makeUser([$this->locationA->id], evaluator: true);
        $participant = $this->makeUser([$this->locationA->id]);

        $this->actingAs($evaluator)
            ->postJson('/forms/tahsin-tilawah/store', $this->validPayload($participant, ['form_id' => 999]))
            ->assertOk()
            ->assertJsonPath('error', false);

        $this->assertDatabaseHas('entry_headers', [
            'form_id' => $this->form->id,
            'user_id' => $participant->id,
            'approver_id' => $evaluator->id,
        ]);
        $this->assertDatabaseHas('entry_details', [
            'question_id' => $this->question->id,
            'string_value' => '2',
        ]);
    }

    public function test_store_rejects_participant_from_other_location(): void
    {
        $evaluator = $this->makeUser([$this->locationA->id], evaluator: true);
        $outsider = $this->makeUser([$this->locationB->id]);

        $this->actingAs($evaluator)
            ->postJson('/forms/tahsin-tilawah/store', $this->validPayload($outsider))
            ->assertStatus(422);

        $this->assertDatabaseCount('entry_headers', 0);
    }

    public function test_store_rejects_question_from_other_form(): void
    {
        $evaluator = $this->makeUser([$this->locationA->id], evaluator: true);
        $participant = $this->makeUser([$this->locationA->id]);

        $this->actingAs($evaluator)
            ->postJson('/forms/tahsin-tilawah/store', $this->validPayload($participant, [
                'counts' => [$this->otherFormQuestion->id => 1],
            ]))
            ->assertStatus(422);

        $this->assertDatabaseCount('entry_headers', 0);
    }

    public function test_store_on_unknown_form_returns_404(): void
    {
        $evaluator = $this->makeUser([$this->locationA->id], evaluator: true);
        $participant = $this->makeUser([$this->locationA->id]);

        $this->actingAs($evaluator)
            ->postJson('/forms/tidak-ada/store', $this->validPayload($participant))
            ->assertNotFound();
    }

    // --- Summary IDOR ---

    private function makeEntry(User $participant, User $evaluator): EntryHeader
    {
        return EntryHeader::create([
            'entry_code' => '20261230000000000',
            'form_id' => $this->form->id,
            'user_id' => $participant->id,
            'approver_id' => $evaluator->id,
            'surah_id' => $this->surahId,
            'page' => 1,
            'verse_start' => 1,
            'verse_end' => 7,
            'entry_date' => '2026-12-30',
        ]);
    }

    public function test_summary_detail_is_hidden_from_other_users(): void
    {
        $evaluator = $this->makeUser([$this->locationA->id], evaluator: true);
        $participant = $this->makeUser([$this->locationA->id]);
        $stranger = $this->makeUser([$this->locationA->id]);
        $entry = $this->makeEntry($participant, $evaluator);

        $this->actingAs($stranger)
            ->get("/summaries/tahsin-tilawah/{$entry->id}")
            ->assertNotFound();
    }

    public function test_summary_detail_is_visible_to_participant_and_evaluator(): void
    {
        $evaluator = $this->makeUser([$this->locationA->id], evaluator: true);
        $participant = $this->makeUser([$this->locationA->id]);
        $entry = $this->makeEntry($participant, $evaluator);

        $this->actingAs($participant)->get("/summaries/tahsin-tilawah/{$entry->id}")->assertOk();
        $this->actingAs($evaluator)->get("/summaries/tahsin-tilawah/{$entry->id}")->assertOk();
    }

    // --- Combobox user ---

    public function test_user_combobox_is_empty_for_user_without_location(): void
    {
        $this->makeUser([$this->locationA->id]);
        $userWithoutLocation = $this->makeUser([], evaluator: true);

        $this->actingAs($userWithoutLocation)
            ->getJson('/api/v1/users/get-combobox')
            ->assertOk()
            ->assertJsonPath('data.locations', []);
    }

    public function test_user_combobox_rejects_location_outside_own(): void
    {
        $this->makeUser([$this->locationB->id]);
        $evaluator = $this->makeUser([$this->locationA->id], evaluator: true);

        $this->actingAs($evaluator)
            ->getJson('/api/v1/users/get-combobox?location_id=' . $this->locationB->id)
            ->assertOk()
            ->assertJsonPath('data.locations', []);
    }

    public function test_legacy_scalar_location_id_is_supported(): void
    {
        $evaluator = $this->makeUser([$this->locationA->id], evaluator: true);
        $evaluator->forceFill(['location_id' => (string) $this->locationA->id])->save();

        $this->actingAs($evaluator)
            ->getJson('/api/v1/users/get-combobox')
            ->assertOk()
            ->assertJsonCount(1, 'data.locations');
    }
}
