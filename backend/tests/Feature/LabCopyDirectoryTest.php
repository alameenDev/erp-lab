<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class LabCopyDirectoryTest extends TestCase
{
    use DatabaseMigrations;

    public function test_copy_directory_is_admin_only_and_includes_labs_beyond_page_one(): void
    {
        $this->seed(ReferenceDataSeeder::class);
        $admin = User::create(['name' => 'Admin', 'role_id' => 1, 'password' => 'test-password', 'email' => 'directory@example.test']);
        $ids = [];
        for ($i = 0; $i < 27; $i++) {
            $lab = User::create(['name' => "Lab $i", 'role_id' => 2, 'password' => $admin->password, 'email' => "directory-$i@example.test"]);
            $ids[] = $lab->id;
        }

        $url = '/api/super-admin/labs';
        $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonCount(25, 'data');
        $options = $this->getJson($url.'?view=copy-options')->assertOk()->json('data');
        $this->assertSame(['id', 'name'], array_keys($options[0]));
        $this->assertEmpty(array_diff($ids, array_column($options, 'id')));
        $this->assertNotContains($admin->id, array_column($options, 'id'));
        $this->getJson($url.'?show_all=1')->assertOk()->assertJsonPath('pagination.last_page', 1)
            ->assertJsonCount(count($options), 'data');
        $this->actingAs($lab)->getJson($url.'?view=copy-options')->assertForbidden();
    }
}
