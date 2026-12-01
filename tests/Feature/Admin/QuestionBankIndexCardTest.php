<?php

namespace Tests\Feature\Admin;

use App\Models\QuestionBank;
use App\Models\QuestionBankCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function qbCardAdmin(): User
{
    return User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);
}

function qbCardGuru(): User
{
    return User::factory()->create([
        'role' => 'guru',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);
}

function qbCardCategory(string $name, array $overrides = []): QuestionBankCategory
{
    return QuestionBankCategory::create(array_merge([
        'name' => $name,
        'slug' => \Illuminate\Support\Str::slug($name),
        'is_active' => true,
    ], $overrides));
}

function qbCardQuestion(User $owner, ?int $categoryId, string $text, array $overrides = []): QuestionBank
{
    return QuestionBank::create(array_merge([
        'created_by' => $owner->id,
        'category_id' => $categoryId,
        'type' => 'mcq_single',
        'question_text' => $text,
        'difficulty' => 'easy',
        'default_points' => 1,
        'options' => [
            ['id' => 'A', 'text' => 'Satu'],
            ['id' => 'B', 'text' => 'Dua'],
        ],
        'correct_answer' => 'A',
        'is_active' => true,
    ], $overrides));
}

/*
|--------------------------------------------------------------------------
| Mode cards
|--------------------------------------------------------------------------
*/

test('admin membuka index tanpa query menampilkan grid card kategori', function () {
    $admin = qbCardAdmin();
    qbCardCategory('Matematika');
    qbCardQuestion($admin, QuestionBankCategory::first()->id, 'Soal rahasia daftar');

    $response = $this->actingAs($admin)->get(route('admin.question-bank.index'));

    $response->assertOk();
    $response->assertSee('Matematika', false);
    $response->assertSee('soal', false);
    // Mode cards tidak merender blok daftar soal.
    $response->assertDontSee('Soal rahasia daftar', false);
});

test('mode cards tidak menumbuhkan jumlah query seiring jumlah kategori', function () {
    $admin = qbCardAdmin();

    // 12 kategori root untuk menguji perilaku agregasi (bukan N+1).
    for ($i = 1; $i <= 12; $i++) {
        $category = qbCardCategory('Kategori ' . $i, ['order' => $i]);
        qbCardQuestion($admin, $category->id, 'Soal kategori ' . $i);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->actingAs($admin)->get(route('admin.question-bank.index'));

    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    $response->assertOk();
    expect($queryCount)->toBeLessThan(15);
});

/*
|--------------------------------------------------------------------------
| Drill-down & filter
|--------------------------------------------------------------------------
*/

test('admin membuka category_id hanya menampilkan soal kategori tersebut', function () {
    $admin = qbCardAdmin();
    $matematika = qbCardCategory('Matematika');
    $fisika = qbCardCategory('Fisika');

    qbCardQuestion($admin, $matematika->id, 'Soal matematika unik');
    qbCardQuestion($admin, $fisika->id, 'Soal fisika unik');

    $response = $this->actingAs($admin)->get(route('admin.question-bank.index', ['category_id' => $matematika->id]));

    $response->assertOk();
    $response->assertSee('Soal matematika unik', false);
    $response->assertDontSee('Soal fisika unik', false);
    $response->assertSee('Matematika', false);
});

test('admin membuka category_id=none hanya menampilkan soal tanpa kategori', function () {
    $admin = qbCardAdmin();
    $matematika = qbCardCategory('Matematika');

    qbCardQuestion($admin, null, 'Soal tanpa kategori unik');
    qbCardQuestion($admin, $matematika->id, 'Soal berkategori unik');

    $response = $this->actingAs($admin)->get(route('admin.question-bank.index', ['category_id' => 'none']));

    $response->assertOk();
    $response->assertSee('Soal tanpa kategori unik', false);
    $response->assertDontSee('Soal berkategori unik', false);
    $response->assertSee('Tanpa Kategori', false);
});

test('admin membuka view=list menampilkan semua soal lintas kategori', function () {
    $admin = qbCardAdmin();
    $matematika = qbCardCategory('Matematika');
    $fisika = qbCardCategory('Fisika');

    qbCardQuestion($admin, $matematika->id, 'Soal matematika list');
    qbCardQuestion($admin, $fisika->id, 'Soal fisika list');

    $response = $this->actingAs($admin)->get(route('admin.question-bank.index', ['view' => 'list']));

    $response->assertOk();
    $response->assertSee('Soal matematika list', false);
    $response->assertSee('Soal fisika list', false);
    $response->assertSee('Semua Soal', false);
});

test('admin membuka search menampilkan mode list dengan header hasil pencarian', function () {
    $admin = qbCardAdmin();
    $matematika = qbCardCategory('Matematika');

    qbCardQuestion($admin, $matematika->id, 'Soal pencarian unik integral');

    $response = $this->actingAs($admin)->get(route('admin.question-bank.index', ['search' => 'integral']));

    $response->assertOk();
    $response->assertSee('Hasil pencarian', false);
    $response->assertSee('Soal pencarian unik integral', false);
});

/*
|--------------------------------------------------------------------------
| Card "Tanpa Kategori", kategori nonaktif, sub-kategori chip
|--------------------------------------------------------------------------
*/

test('card tanpa kategori muncul bila ada soal tanpa kategori', function () {
    $admin = qbCardAdmin();
    qbCardCategory('Matematika');
    qbCardQuestion($admin, null, 'Soal lepas');

    $this->actingAs($admin)
        ->get(route('admin.question-bank.index'))
        ->assertOk()
        ->assertSee('Tanpa Kategori', false);
});

test('card tanpa kategori tidak muncul bila tidak ada soal tanpa kategori', function () {
    $admin = qbCardAdmin();
    $matematika = qbCardCategory('Matematika');
    qbCardQuestion($admin, $matematika->id, 'Soal terkelompok');

    $this->actingAs($admin)
        ->get(route('admin.question-bank.index'))
        ->assertOk()
        ->assertDontSee('Tanpa Kategori', false);
});

test('kategori nonaktif tetap tampil dengan badge Nonaktif', function () {
    $admin = qbCardAdmin();
    qbCardCategory('Kategori Lama', ['is_active' => false]);

    $this->actingAs($admin)
        ->get(route('admin.question-bank.index'))
        ->assertOk()
        ->assertSee('Kategori Lama', false)
        ->assertSee('Nonaktif', false);
});

test('sub-kategori tampil sebagai chip di card induk bukan card terpisah', function () {
    $admin = qbCardAdmin();
    $parent = qbCardCategory('Aljabar');
    $child = qbCardCategory('Persamaan Linear', ['parent_id' => $parent->id]);

    $response = $this->actingAs($admin)->get(route('admin.question-bank.index'));

    $response->assertOk();
    $response->assertSee('Aljabar', false);
    // Chip menampilkan nama sub-kategori.
    $response->assertSee('Persamaan Linear', false);
    // Namun sub-kategori tidak menjadi card/drill-down sendiri.
    $response->assertDontSee(route('admin.question-bank.index', ['category_id' => $child->id]), false);
});

/*
|--------------------------------------------------------------------------
| Keamanan sort_by
|--------------------------------------------------------------------------
*/

test('sort_by berbahaya tidak menyebabkan error dan fallback ke created_at', function () {
    $admin = qbCardAdmin();
    $matematika = qbCardCategory('Matematika');
    qbCardQuestion($admin, $matematika->id, 'Soal aman');

    $response = $this->actingAs($admin)->get(route('admin.question-bank.index', [
        'view' => 'list',
        'sort_by' => 'id; DROP TABLE question_bank',
        'sort_order' => 'desc; DROP TABLE',
    ]));

    $response->assertOk();
    $response->assertSee('Soal aman', false);
    expect(QuestionBank::count())->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Guru: hitungan hanya soal miliknya
|--------------------------------------------------------------------------
*/

test('guru hanya menghitung soal miliknya di card kategori', function () {
    $guru1 = qbCardGuru();
    $guru2 = qbCardGuru();
    $category = qbCardCategory('Matematika');

    qbCardQuestion($guru1, $category->id, 'Soal guru satu');
    qbCardQuestion($guru2, $category->id, 'Soal guru dua');

    $response = $this->actingAs($guru1)->get(route('guru.question-bank.index'));

    $response->assertOk();
    $response->assertSee('Matematika', false);
    // Card guru1 hanya menghitung 1 soal (bukan 2).
    $response->assertSee('1 soal', false);
    $response->assertDontSee('2 soal', false);
});
