<?php

namespace Tests\Feature\Admin;

use App\Imports\UsersImport;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

function importClassMake(array $attributes = []): SchoolClass
{
    return SchoolClass::create(array_merge([
        'name' => 'Kelas 10A',
        'education_level' => 'sma',
        'capacity' => 30,
        'is_general' => false,
    ], $attributes));
}

function importClassMakeAdmin(): User
{
    return User::factory()->create([
        'role' => 'admin',
        'email_verified_at' => now(),
        'is_active' => true,
    ]);
}

/**
 * Membuat file XLSX dengan header lengkap 9 kolom (termasuk `kelas`).
 * $dataRows: array of assoc array dengan key sesuai header.
 */
function importClassUploadFile(array $dataRows): UploadedFile
{
    $headers = ['name', 'email', 'role', 'kelas', 'phone', 'birth_date', 'gender', 'address', 'status'];

    $sheetRows = [$headers];
    foreach ($dataRows as $row) {
        $sheetRows[] = array_map(fn ($header) => $row[$header] ?? null, $headers);
    }

    $spreadsheet = new Spreadsheet;
    $spreadsheet->getActiveSheet()->fromArray($sheetRows, null, 'A1');

    $path = tempnam(sys_get_temp_dir(), 'users_import_class_').'.xlsx';
    (new Xlsx($spreadsheet))->save($path);

    return new UploadedFile(
        $path,
        'users-import-class.xlsx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true
    );
}

/*
|--------------------------------------------------------------------------
| Resolusi nama kelas -> school_class_id
|--------------------------------------------------------------------------
*/

test('import mengisi school_class_id dari nama kelas yang valid', function () {
    $class = importClassMake(['name' => 'Kelas 10A']);

    $import = new UsersImport;
    $prepared = $import->prepareForValidation([
        'name' => 'Siswa Baru',
        'email' => 'siswakelas@example.com',
        'role' => 'siswa',
        'kelas' => 'Kelas 10A',
    ]);

    expect($prepared)->toHaveKey('school_class_id');
    expect($prepared['school_class_id'])->toBe($class->id);

    // Tidak ada validation failure untuk nama kelas yang valid
    expect(\Illuminate\Support\Facades\Validator::make($prepared, $import->rules())->fails())->toBeFalse();

    $user = $import->model($prepared);

    expect($user)->toBeInstanceOf(User::class);
    expect($user->school_class_id)->toBe($class->id);
});

test('resolusi nama kelas case-insensitive dan toleran spasi ganda', function () {
    $class = importClassMake(['name' => 'Kelas 10A']);

    $import = new UsersImport;
    $prepared = $import->prepareForValidation([
        'name' => 'Siswa Spasi',
        'email' => 'siswaspasi@example.com',
        'role' => 'siswa',
        'kelas' => '  kElAs   10a  ',
    ]);

    expect($prepared['school_class_id'])->toBe($class->id);
});

test('nama kelas tidak ditemukan membuat baris gagal dengan pesan tidak ditemukan', function () {
    importClassMake(['name' => 'Kelas 10A']);

    $import = new UsersImport;
    $prepared = $import->prepareForValidation([
        'name' => 'Siswa Salah',
        'email' => 'siswasalah@example.com',
        'role' => 'siswa',
        'kelas' => 'Kelas Tidak Ada',
    ]);

    // prepareForValidation tidak melempar exception (agar tidak menggagalkan seluruh file)
    expect($prepared['school_class_id'])->toBeNull();

    $validator = \Illuminate\Support\Facades\Validator::make($prepared, $import->rules());
    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->get('kelas')[0])->toContain('tidak ditemukan');
});

test('nama kelas ambigu (lebih dari satu nama sama) membuat baris gagal', function () {
    importClassMake(['name' => 'Kelas Duplikat']);
    importClassMake(['name' => 'Kelas Duplikat', 'education_level' => 'smp']);

    $import = new UsersImport;
    $prepared = $import->prepareForValidation([
        'name' => 'Siswa Ambigu',
        'email' => 'siswaambigu@example.com',
        'role' => 'siswa',
        'kelas' => 'kelas duplikat',
    ]);

    $validator = \Illuminate\Support\Facades\Validator::make($prepared, $import->rules());
    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->get('kelas')[0])->toContain('ambigu');
});

/*
|--------------------------------------------------------------------------
| Perilaku kelas pada update & create
|--------------------------------------------------------------------------
*/

test('kelas kosong tidak mengubah kelas existing saat update', function () {
    $class = importClassMake(['name' => 'Kelas 11B']);
    $user = User::factory()->create([
        'name' => 'Siswa Lama',
        'email' => 'siswalama@example.com',
        'role' => 'siswa',
        'school_class_id' => $class->id,
    ]);

    $import = new UsersImport;

    foreach (['', '-'] as $blankValue) {
        $prepared = $import->prepareForValidation([
            'id' => $user->id,
            'name' => 'Siswa Lama',
            'email' => 'siswalama@example.com',
            'role' => 'siswa',
            'kelas' => $blankValue,
        ]);

        expect($prepared['school_class_id'])->toBeNull();

        $import->model($prepared);

        expect($user->fresh()->school_class_id)->toBe($class->id);
    }
});

test('user baru siswa tanpa kelas otomatis memakai SchoolClass general', function () {
    $import = new UsersImport;
    $prepared = $import->prepareForValidation([
        'name' => 'Siswa Tanpa Kelas',
        'email' => 'siswatanpakelas@example.com',
        'role' => 'siswa',
    ]);

    $user = $import->model($prepared);
    $user->save();

    expect($user->school_class_id)->toBe(SchoolClass::general()->id);
    expect(User::where('email', 'siswatanpakelas@example.com')->first()->school_class_id)
        ->toBe(SchoolClass::general()->id);
});

test('user baru guru tanpa kelas memiliki school_class_id null', function () {
    $import = new UsersImport;
    $prepared = $import->prepareForValidation([
        'name' => 'Guru Tanpa Kelas',
        'email' => 'gurutanpakelas@example.com',
        'role' => 'guru',
    ]);

    $user = $import->model($prepared);
    $user->save();

    expect($user->school_class_id)->toBeNull();
    expect(User::where('email', 'gurutanpakelas@example.com')->first()->school_class_id)->toBeNull();
});

test('import kelas tidak menimbulkan query N+1 (map kelas di-cache)', function () {
    importClassMake(['name' => 'Kelas 10A']);

    $import = new UsersImport;

    // Panggilan pertama mengisi cache.
    $import->prepareForValidation([
        'name' => 'Pemanasan',
        'email' => 'pemanasan@example.com',
        'role' => 'siswa',
        'kelas' => 'Kelas 10A',
    ]);

    $expectedId = SchoolClass::where('name', 'Kelas 10A')->value('id');

    $classQueries = 0;
    DB::listen(function ($query) use (&$classQueries) {
        if (str_contains($query->sql, 'school_classes')) {
            $classQueries++;
        }
    });

    for ($i = 1; $i <= 5; $i++) {
        $prepared = $import->prepareForValidation([
            'name' => "Siswa {$i}",
            'email' => "siswa{$i}@example.com",
            'role' => 'siswa',
            'kelas' => 'Kelas 10A',
        ]);

        expect($prepared['school_class_id'])->toBe($expectedId);
    }

    expect($classQueries)->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Template Excel
|--------------------------------------------------------------------------
*/

test('template import mengandung header kelas di kolom D', function () {
    $admin = importClassMakeAdmin();

    $response = $this->actingAs($admin)->get(route('admin.users.template'));
    $response->assertOk();

    $source = $response->baseResponse->getFile()->getPathname();
    $copy = tempnam(sys_get_temp_dir(), 'template_users_').'.xlsx';
    copy($source, $copy);

    $sheet = IOFactory::load($copy)->getActiveSheet();
    $headers = $sheet->rangeToArray('A1:I1')[0];

    expect($headers)->toBe([
        'name', 'email', 'role', 'kelas', 'phone', 'birth_date', 'gender', 'address', 'status',
    ]);

    @unlink($copy);
});

/*
|--------------------------------------------------------------------------
| End-to-end: kegagalan kelas hanya menggagalkan barisnya
|--------------------------------------------------------------------------
*/

test('import HTTP: kelas valid terisi, kelas tak dikenal hanya menggagalkan baris itu', function () {
    $class = importClassMake(['name' => 'Kelas 10A']);
    $admin = importClassMakeAdmin();

    $file = importClassUploadFile([
        ['name' => 'Siswa Kelas', 'email' => 'kelas.valid@example.com', 'role' => 'siswa', 'kelas' => 'kelas 10a'],
        ['name' => 'Siswa Nyasar', 'email' => 'kelas.salah@example.com', 'role' => 'siswa', 'kelas' => 'Kelas Hantu'],
        ['name' => 'Siswa Biasa', 'email' => 'kelas.kosong@example.com', 'role' => 'siswa'],
    ]);

    $response = $this->actingAs($admin)->post(route('admin.users.import.store'), ['file' => $file]);

    $response->assertSessionHas('success', 'Data user berhasil diimpor! (2 baru, 0 diperbarui, 1 gagal) (cek log untuk detail)');

    expect(User::where('email', 'kelas.valid@example.com')->value('school_class_id'))->toBe($class->id);
    expect(User::where('email', 'kelas.salah@example.com')->count())->toBe(0);

    // siswa baru tanpa kelas kolom -> fallback kelas umum
    expect(User::where('email', 'kelas.kosong@example.com')->value('school_class_id'))
        ->toBe(SchoolClass::general()->id);

    $joined = implode(' | ', session('import_errors') ?? []);
    expect($joined)->toContain('tidak ditemukan');
});

test('halaman form import menampilkan daftar nama kelas valid', function () {
    importClassMake(['name' => 'Kelas 12 IPA 1']);
    $admin = importClassMakeAdmin();

    $response = $this->actingAs($admin)->get(route('admin.users.import'));

    $response->assertOk();
    $response->assertSee('Kelas 12 IPA 1');
    $response->assertSee('kelas');
});
