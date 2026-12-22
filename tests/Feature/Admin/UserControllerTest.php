<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class UserControllerTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createStudyPrepSchema();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get(route('admin.users.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_student_cannot_access_user_management(): void
    {
        $student = User::factory()->create(['role' => 'student']);

        $response = $this->actingAs($student)->get(route('admin.users.index'));

        $response->assertForbidden();
    }

    public function test_admin_can_view_user_management_screen(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertViewIs('admin.users.index');
        $response->assertSee('Quản lý người dùng');
        $response->assertSee('TỔNG SỐ NGƯỜI DÙNG');
        $response->assertSee('GIẢNG VIÊN &amp; NHÂN SỰ', false);
        $response->assertSee('TÀI KHOẢN BỊ KHÓA');
        $response->assertSee('Xuất CSV');
        $response->assertSee('Thêm người dùng');
    }

    public function test_admin_can_create_new_user(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'full_name' => 'John Doe',
            'email' => 'johndoe@studyprep.edu.vn',
            'user_name' => 'johndoe',
            'password' => 'secret123',
            'role' => 'student',
            'status' => 'ACTIVE',
            'energy' => 35,
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseHas('users', [
            'email' => 'johndoe@studyprep.edu.vn',
            'full_name' => 'John Doe',
            'role' => 'student',
            'status' => 'ACTIVE',
            'energy' => 35,
        ]);
    }

    public function test_cannot_create_duplicate_email(): void
    {
        $admin = User::factory()->admin()->create();
        User::factory()->create(['email' => 'existing@studyprep.com']);

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'full_name' => 'User Two',
            'email' => 'existing@studyprep.com',
            'password' => 'secret123',
            'role' => 'student',
            'status' => 'ACTIVE',
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_cannot_create_user_with_missing_full_name_or_invalid_fields(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->post(route('admin.users.store'), [
            'full_name' => '',
            'email' => 'not-an-email',
            'password' => '123',
            'role' => 'invalid-role',
            'status' => 'INVALID_STATUS',
        ]);

        $response->assertSessionHasErrors(['full_name', 'email', 'password', 'role', 'status']);
    }

    public function test_cannot_update_user_with_missing_full_name(): void
    {
        $admin = User::factory()->admin()->create();
        $targetUser = User::factory()->create();

        $response = $this->actingAs($admin)->put(route('admin.users.update', $targetUser->user_id), [
            'full_name' => '',
            'email' => $targetUser->email,
            'role' => 'student',
            'status' => 'ACTIVE',
        ]);

        $response->assertSessionHasErrors('full_name');
    }

    public function test_admin_can_update_user(): void
    {
        $admin = User::factory()->admin()->create();
        $targetUser = User::factory()->create(['full_name' => 'Original Name']);

        $response = $this->actingAs($admin)->put(route('admin.users.update', $targetUser->user_id), [
            'full_name' => 'Updated Name',
            'email' => $targetUser->email,
            'role' => 'teacher',
            'status' => 'ACTIVE',
            'energy' => 50,
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseHas('users', [
            'user_id' => $targetUser->user_id,
            'full_name' => 'Updated Name',
            'role' => 'teacher',
            'energy' => 50,
        ]);
    }

    public function test_admin_cannot_demote_self_or_lock_self(): void
    {
        $admin = User::factory()->admin()->create();

        // Attempt to demote own admin role
        $response = $this->actingAs($admin)->put(route('admin.users.update', $admin->user_id), [
            'full_name' => $admin->full_name,
            'email' => $admin->email,
            'role' => 'student',
            'status' => 'ACTIVE',
        ]);
        $response->assertSessionHas('error');

        // Attempt to lock own account
        $responseLock = $this->actingAs($admin)->put(route('admin.users.update', $admin->user_id), [
            'full_name' => $admin->full_name,
            'email' => $admin->email,
            'role' => 'admin',
            'status' => 'LOCKED',
        ]);
        $responseLock->assertSessionHas('error');
    }

    public function test_admin_can_toggle_user_lock_status(): void
    {
        $admin = User::factory()->admin()->create();
        $targetUser = User::factory()->create(['status' => 'ACTIVE']);

        $response = $this->actingAs($admin)->patch(route('admin.users.toggle-status', $targetUser->user_id));

        $response->assertRedirect();
        $this->assertEquals('LOCKED', $targetUser->fresh()->status);

        // Toggle back to ACTIVE
        $this->actingAs($admin)->patch(route('admin.users.toggle-status', $targetUser->user_id));
        $this->assertEquals('ACTIVE', $targetUser->fresh()->status);
    }

    public function test_admin_can_reset_user_password(): void
    {
        $admin = User::factory()->admin()->create();
        $targetUser = User::factory()->create();

        $response = $this->actingAs($admin)->patch(route('admin.users.reset-password', $targetUser->user_id), [
            'new_password' => 'StudyPrep@9999',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
    }

    public function test_admin_can_delete_user(): void
    {
        $admin = User::factory()->admin()->create();
        $targetUser = User::factory()->create();

        $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $targetUser->user_id));

        $response->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseMissing('users', [
            'user_id' => $targetUser->user_id,
        ]);
    }

    public function test_admin_cannot_delete_self(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->delete(route('admin.users.destroy', $admin->user_id));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('users', [
            'user_id' => $admin->user_id,
        ]);
    }

    public function test_admin_can_perform_bulk_actions(): void
    {
        $admin = User::factory()->admin()->create();
        $user1 = User::factory()->create(['status' => 'ACTIVE']);
        $user2 = User::factory()->create(['status' => 'ACTIVE']);

        // Bulk lock
        $responseLock = $this->actingAs($admin)->post(route('admin.users.bulk-action'), [
            'action' => 'lock',
            'user_ids' => [$user1->user_id, $user2->user_id],
        ]);
        $responseLock->assertRedirect(route('admin.users.index'));
        $this->assertEquals('LOCKED', $user1->fresh()->status);
        $this->assertEquals('LOCKED', $user2->fresh()->status);

        // Bulk unlock
        $responseUnlock = $this->actingAs($admin)->post(route('admin.users.bulk-action'), [
            'action' => 'unlock',
            'user_ids' => [$user1->user_id, $user2->user_id],
        ]);
        $responseUnlock->assertRedirect(route('admin.users.index'));
        $this->assertEquals('ACTIVE', $user1->fresh()->status);
        $this->assertEquals('ACTIVE', $user2->fresh()->status);

        // Bulk delete
        $responseDel = $this->actingAs($admin)->post(route('admin.users.bulk-action'), [
            'action' => 'delete',
            'user_ids' => [$user1->user_id, $user2->user_id],
        ]);
        $responseDel->assertRedirect(route('admin.users.index'));
        $this->assertDatabaseMissing('users', ['user_id' => $user1->user_id]);
        $this->assertDatabaseMissing('users', ['user_id' => $user2->user_id]);
    }

    public function test_admin_can_export_users_to_csv(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.users.export'));

        $response->assertOk();
        $this->assertTrue(str_contains((string) $response->headers->get('Content-Disposition'), 'studyprep_users_'));
    }

    public function test_admin_can_download_sample_csv(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get(route('admin.users.sample-csv'));

        $response->assertOk();
        $this->assertTrue(str_contains((string) $response->headers->get('Content-Disposition'), 'sample_users_template.csv'));
    }

    public function test_admin_can_import_users_from_csv(): void
    {
        $admin = User::factory()->admin()->create();

        $csvContent = "Full Name,Email,Role,Status,Password\n"
            ."Imported Student,imported.student@example.com,student,ACTIVE,Secret123\n"
            ."Imported Teacher,imported.teacher@example.com,teacher,ACTIVE,Secret123\n";

        $file = UploadedFile::fake()->createWithContent('users.csv', $csvContent);

        $response = $this->actingAs($admin)->post(route('admin.users.import'), [
            'csv_file' => $file,
        ]);

        $response->assertRedirect(route('admin.users.index'));
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('users', ['email' => 'imported.student@example.com']);
        $this->assertDatabaseHas('users', ['email' => 'imported.teacher@example.com', 'role' => 'teacher']);
    }

    public function test_admin_cannot_lock_or_delete_self_via_toggle_or_bulk_action_and_short_reset_password_is_rejected(): void
    {
        $admin = User::factory()->admin()->create(['status' => 'ACTIVE']);
        $target = User::factory()->create(['status' => 'ACTIVE']);

        // 1. Chặn tự khóa tài khoản đang đăng nhập qua PATCH toggle-status
        $toggleSelf = $this->actingAs($admin)->patch(route('admin.users.toggle-status', $admin->user_id));
        $toggleSelf->assertSessionHas('error');
        $this->assertSame('ACTIVE', $admin->fresh()->status);

        // 2. Chặn tự khóa / tự xóa qua bulk-action
        $bulkSelfLock = $this->actingAs($admin)->post(route('admin.users.bulk-action'), [
            'action' => 'lock',
            'user_ids' => [$admin->user_id],
        ]);
        $bulkSelfLock->assertSessionHas('error');
        $this->assertSame('ACTIVE', $admin->fresh()->status);

        $bulkSelfDelete = $this->actingAs($admin)->post(route('admin.users.bulk-action'), [
            'action' => 'delete',
            'user_ids' => [$admin->user_id],
        ]);
        $bulkSelfDelete->assertSessionHas('error');
        $this->assertDatabaseHas('users', ['user_id' => $admin->user_id]);

        // 3. Reset mật khẩu quá ngắn (< 6 ký tự) bị từ chối
        $shortReset = $this->actingAs($admin)->patch(route('admin.users.reset-password', $target->user_id), [
            'new_password' => '123',
        ]);
        $shortReset->assertSessionHas('error');
    }

    public function test_users_index_renders_read_only_view_details_modal_and_button(): void
    {
        $admin = User::factory()->admin()->create();
        $student = User::factory()->create([
            'full_name' => 'Tran Van Chi Tiet',
            'email' => 'chitiet@studyprep.test',
        ]);

        $response = $this->actingAs($admin)->get(route('admin.users.index'));

        $response->assertOk();
        $response->assertSee('openViewUserModal(');
        $response->assertSee('id="modal-view-user"', false);
        $response->assertSee('Chi tiết tài khoản người dùng');
        $response->assertSee('user_vocabularies_count');
        $response->assertSee($student->email);
    }

    public function test_store_enforces_minimum_8_character_password_boundaries_and_hashes_password(): void
    {
        $admin = User::factory()->admin()->create();

        // TC01: Empty password
        $emptyResp = $this->actingAs($admin)->post(route('admin.users.store'), [
            'full_name' => 'Empty Pass',
            'email' => 'empty@studyprep.test',
            'password' => '',
            'role' => 'student',
            'status' => 'ACTIVE',
        ]);
        $emptyResp->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'empty@studyprep.test']);

        // TC02, TC03, TC04, TC08: 5, 6, 7 chars rejected by backend
        foreach (['12345', '123456', '1234567'] as $shortPassword) {
            $email = 'short'.strlen($shortPassword).'@studyprep.test';
            $resp = $this->actingAs($admin)->post(route('admin.users.store'), [
                'full_name' => 'Short Pass',
                'email' => $email,
                'password' => $shortPassword,
                'role' => 'student',
                'status' => 'ACTIVE',
            ]);

            $resp->assertSessionHasErrors('password');
            $this->assertSame('Mật khẩu phải có ít nhất 8 ký tự.', session('errors')->first('password'));
            $this->assertDatabaseMissing('users', ['email' => $email]);
        }

        // TC05, TC06, TC14: 8 and 9 chars succeed and are hashed
        foreach (['12345678', '123456789'] as $validPassword) {
            $email = 'valid'.strlen($validPassword).'@studyprep.test';
            $resp = $this->actingAs($admin)->post(route('admin.users.store'), [
                'full_name' => 'Valid Pass',
                'email' => $email,
                'password' => $validPassword,
                'role' => 'student',
                'status' => 'ACTIVE',
            ]);

            $resp->assertRedirect(route('admin.users.index'));
            $created = User::where('email', $email)->firstOrFail();
            $this->assertNotSame($validPassword, $created->password_hash);
            $this->assertTrue(Hash::check($validPassword, $created->password_hash));
        }
    }

    public function test_update_and_reset_password_enforce_minimum_8_characters_and_preserve_existing_password_when_blank(): void
    {
        $admin = User::factory()->admin()->create();
        $target = User::factory()->create([
            'password_hash' => Hash::make('OldPass@123'),
        ]);
        $originalHash = $target->password_hash;

        // TC09: Edit user without entering new password preserves old hash
        $blankUpdate = $this->actingAs($admin)->put(route('admin.users.update', $target->user_id), [
            'full_name' => 'Updated Without Password',
            'email' => $target->email,
            'role' => 'student',
            'status' => 'ACTIVE',
            'password' => '',
        ]);
        $blankUpdate->assertRedirect(route('admin.users.index'));
        $this->assertSame($originalHash, $target->fresh()->password_hash);

        // TC10: Edit user with 7-char password rejected and preserves old hash
        $shortUpdate = $this->actingAs($admin)->put(route('admin.users.update', $target->user_id), [
            'full_name' => 'Short Update',
            'email' => $target->email,
            'role' => 'student',
            'status' => 'ACTIVE',
            'password' => '1234567',
        ]);
        $shortUpdate->assertSessionHasErrors('password');
        $this->assertSame('Mật khẩu phải có ít nhất 8 ký tự.', session('errors')->first('password'));
        $this->assertSame($originalHash, $target->fresh()->password_hash);

        // TC11: Edit user with 8-char password succeeds
        $validUpdate = $this->actingAs($admin)->put(route('admin.users.update', $target->user_id), [
            'full_name' => 'Valid Update',
            'email' => $target->email,
            'role' => 'student',
            'status' => 'ACTIVE',
            'password' => 'NewPass8',
        ]);
        $validUpdate->assertRedirect(route('admin.users.index'));
        $this->assertTrue(Hash::check('NewPass8', $target->fresh()->password_hash));

        // Reset password with 7 chars rejected
        $shortReset = $this->actingAs($admin)->patch(route('admin.users.reset-password', $target->user_id), [
            'new_password' => '1234567',
        ]);
        $shortReset->assertSessionHas('error', 'Mật khẩu phải có ít nhất 8 ký tự.');
        $this->assertTrue(Hash::check('NewPass8', $target->fresh()->password_hash));
    }

    public function test_admin_created_user_can_login_and_legacy_short_password_account_is_not_locked_out(): void
    {
        $admin = User::factory()->admin()->create();

        // Admin creates student with 8-char password
        $this->actingAs($admin)->post(route('admin.users.store'), [
            'full_name' => 'New Student',
            'email' => 'newstudent8@studyprep.test',
            'password' => 'Pass1234',
            'role' => 'student',
            'status' => 'ACTIVE',
        ])->assertRedirect(route('admin.users.index'));

        $this->post(route('logout'));

        // TC13: Wrong password rejected
        $wrongLogin = $this->post(route('login.store'), [
            'email' => 'newstudent8@studyprep.test',
            'password' => 'WrongPass',
        ]);
        $wrongLogin->assertSessionHasErrors('email');
        $this->assertGuest();

        // TC12: Login with newly created 8-char password succeeds
        $okLogin = $this->post(route('login.store'), [
            'email' => 'newstudent8@studyprep.test',
            'password' => 'Pass1234',
        ]);
        $okLogin->assertRedirect('/luyen-tap');
        $this->assertAuthenticated();
        $this->post(route('logout'));

        // TC16: Existing legacy account with 6-char password can still log in
        User::factory()->create([
            'email' => 'legacy6@studyprep.test',
            'password_hash' => Hash::make('123456'),
            'role' => 'student',
            'status' => 'ACTIVE',
        ]);

        $legacyLogin = $this->post(route('login.store'), [
            'email' => 'legacy6@studyprep.test',
            'password' => '123456',
        ]);
        $legacyLogin->assertRedirect('/luyen-tap');
        $this->assertAuthenticated();
    }
}
