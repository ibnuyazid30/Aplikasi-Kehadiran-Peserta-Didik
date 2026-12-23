<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\Pengaturan;
use App\Services\PdfService;
use App\Services\PeringatanService;
use DateTimeZone;
use finfo;

/**
 * Pengaturan Sekolah: identitas & kop, password default, batas edit, ambang keaktifan,
 * batas alpa/cabut Siswa Perlu Perhatian, zona waktu.
 */
final class PengaturanController extends AdminController
{
    private const LOGO_MAKS_BYTE = 1048576; // 1 MB
    private const LOGO_MIME = ['image/png' => 'png', 'image/jpeg' => 'jpg'];
    private const POLA_LOGO = '/^logo_[a-f0-9]{32}\.(png|jpg)$/';

    /** Logo di kop: key pengaturan => [nama field upload, nama field hapus, label]. */
    private const LOGO = [
        'logo_sekolah' => ['logo', 'hapus_logo', 'Logo sekolah'],
        'logo_pemda'   => ['logo_pemda', 'hapus_logo_pemda', 'Logo pemerintah daerah'],
    ];

    /** Batas teks multi-baris di kop. */
    private const KOP_MAKS_BARIS = 5;
    private const KOP_MAKS_KARAKTER = 500;

    public function edit(Request $request): Response
    {
        return $this->view('admin/pengaturan/index', [
            'title'      => 'Pengaturan Sekolah',
            // Instalasi lama belum punya baris batas peringatan: tampilkan nilai bawaan yang sedang dipakai.
            'p'          => Pengaturan::all() + [
                'batas_alpa_hari' => (string) PeringatanService::BATAS_ALPA,
                'batas_cabut_jam' => (string) PeringatanService::BATAS_CABUT,
            ],
            'zonaWaktu'  => DateTimeZone::listIdentifiers(DateTimeZone::ASIA),
        ]);
    }

    public function update(Request $request): Response
    {
        $input = [
            'nama_sekolah'        => $request->string('nama_sekolah'),
            'kop_instansi'        => self::teksBaris($request->raw('kop_instansi')),
            'alamat_sekolah'      => self::teksBaris($request->raw('alamat_sekolah')),
            'kepala_sekolah_nama' => $request->string('kepala_sekolah_nama'),
            'kepala_sekolah_nip'  => preg_replace('/\s+/', '', $request->string('kepala_sekolah_nip')) ?? '',
            'zona_waktu'          => $request->string('zona_waktu'),
            'batas_edit_hari'     => $request->string('batas_edit_hari'),
            'ambang_rajin'        => $request->string('ambang_rajin'),
            'ambang_cukup'        => $request->string('ambang_cukup'),
            'batas_alpa_hari'     => $request->string('batas_alpa_hari'),
            'batas_cabut_jam'     => $request->string('batas_cabut_jam'),
        ];
        $pwGuru = $request->raw('password_default_guru');
        $pwSek = $request->raw('password_default_sekretaris');
        $errors = [];

        if ($input['nama_sekolah'] === '') {
            $errors['nama_sekolah'] = 'Nama sekolah wajib diisi.';
        }
        foreach (['kop_instansi' => 'Baris instansi', 'alamat_sekolah' => 'Alamat'] as $key => $label) {
            if (mb_strlen($input[$key]) > self::KOP_MAKS_KARAKTER) {
                $errors[$key] = $label . ' maksimal ' . self::KOP_MAKS_KARAKTER . ' karakter.';
            } elseif (substr_count($input[$key], "\n") >= self::KOP_MAKS_BARIS) {
                $errors[$key] = $label . ' maksimal ' . self::KOP_MAKS_BARIS . ' baris.';
            }
        }
        if ($input['kepala_sekolah_nip'] !== '' && !preg_match('/^[0-9]{18}$/', $input['kepala_sekolah_nip'])) {
            $errors['kepala_sekolah_nip'] = 'NIP kepala sekolah harus 18 digit angka (boleh dikosongkan).';
        }
        if (!in_array($input['zona_waktu'], DateTimeZone::listIdentifiers(), true)) {
            $errors['zona_waktu'] = 'Zona waktu tidak valid.';
        }
        if (!ctype_digit($input['batas_edit_hari']) || (int) $input['batas_edit_hari'] > 60) {
            $errors['batas_edit_hari'] = 'Batas edit berupa angka 0 sampai 60 hari.';
        }
        $rajin = ctype_digit($input['ambang_rajin']) ? (int) $input['ambang_rajin'] : -1;
        $cukup = ctype_digit($input['ambang_cukup']) ? (int) $input['ambang_cukup'] : -1;
        if ($rajin < 1 || $rajin > 100) {
            $errors['ambang_rajin'] = 'Ambang Rajin berupa angka 1 sampai 100.';
        }
        if ($cukup < 0 || $cukup > 99) {
            $errors['ambang_cukup'] = 'Ambang Cukup berupa angka 0 sampai 99.';
        } elseif ($rajin > 0 && $cukup >= $rajin) {
            $errors['ambang_cukup'] = 'Ambang Cukup harus lebih kecil dari ambang Rajin.';
        }
        if (!ctype_digit($input['batas_alpa_hari']) || (int) $input['batas_alpa_hari'] > PeringatanService::HARI) {
            $errors['batas_alpa_hari'] = 'Batas Alpa berupa angka 0 sampai ' . PeringatanService::HARI . ' hari.';
        }
        if (!ctype_digit($input['batas_cabut_jam']) || (int) $input['batas_cabut_jam'] > 100) {
            $errors['batas_cabut_jam'] = 'Batas Cabut berupa angka 0 sampai 100 jam.';
        }
        $min = (int) config('app.password.min_length', 5);
        foreach (['password_default_guru' => $pwGuru, 'password_default_sekretaris' => $pwSek] as $key => $pw) {
            if ($pw !== '' && (mb_strlen($pw) < $min || strlen($pw) > 72)) {
                $errors[$key] = "Password default minimal $min karakter (maksimal 72).";
            }
        }
        foreach (['guru' => $pwGuru, 'sekretaris' => $pwSek] as $jenis => $pw) {
            if ($pw === '' && Pengaturan::get("password_default_{$jenis}_hash") === null) {
                $errors["password_default_$jenis"] = 'Password default belum pernah diatur, wajib diisi.';
            }
        }

        $logoBaru = [];
        foreach (self::LOGO as $key => [$field, , $label]) {
            $file = $request->file($field);
            if ($file !== null && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $logoBaru[$key] = $this->validasiLogo($file, $errors, $field, $label);
            }
        }

        if ($errors !== []) {
            // Logo yang sudah tersimpan sementara dibuang bila ada error lain.
            foreach ($logoBaru as $nama) {
                if ($nama !== null) {
                    @unlink(storage_path('uploads/' . $nama));
                }
            }
            return $this->backWithErrors('/admin/pengaturan', $errors, $input);
        }

        $lama = Pengaturan::all();
        foreach ($input as $key => $value) {
            Pengaturan::set($key, str_starts_with($key, 'batas_') || str_starts_with($key, 'ambang_') ? (string) (int) $value : $value);
        }
        $berubah = array_keys(array_diff_assoc($input, array_intersect_key($lama, $input)));
        if ($pwGuru !== '') {
            Pengaturan::set('password_default_guru_hash', password_hash($pwGuru, PASSWORD_DEFAULT));
            $berubah[] = 'password_default_guru';
        }
        if ($pwSek !== '') {
            Pengaturan::set('password_default_sekretaris_hash', password_hash($pwSek, PASSWORD_DEFAULT));
            $berubah[] = 'password_default_sekretaris';
        }
        foreach (self::LOGO as $key => [, $hapus]) {
            $logoLama = (string) ($lama[$key] ?? '');
            if (isset($logoBaru[$key])) {
                Pengaturan::set($key, $logoBaru[$key]);
                $berubah[] = $key;
            } elseif ($request->string($hapus) === '1' && $logoLama !== '') {
                Pengaturan::set($key, '');
                $berubah[] = $key . ' (dihapus)';
            } else {
                continue;
            }
            if ($logoLama !== '' && preg_match(self::POLA_LOGO, $logoLama)) {
                @unlink(storage_path('uploads/' . $logoLama));
            }
        }
        AuditLog::catat('ubah', 'pengaturan', null, null, ['kolom' => $berubah]);
        return $this->success('/admin/pengaturan', 'Pengaturan disimpan.');
    }

    /**
     * Validasi MIME (dari isi file) dan ukuran, lalu simpan dengan nama acak di storage/uploads.
     */
    private function validasiLogo(array $file, array &$errors, string $field, string $label): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $errors[$field] = "Upload $label gagal. Pastikan ukuran file tidak melebihi 1 MB.";
            return null;
        }
        if ((int) $file['size'] > self::LOGO_MAKS_BYTE) {
            $errors[$field] = "Ukuran $label maksimal 1 MB.";
            return null;
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
        if (!isset(self::LOGO_MIME[$mime]) || @getimagesize((string) $file['tmp_name']) === false) {
            $errors[$field] = "$label harus berupa gambar PNG atau JPG.";
            return null;
        }
        $nama = 'logo_' . bin2hex(random_bytes(16)) . '.' . self::LOGO_MIME[$mime];
        $dir = storage_path('uploads');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $nama)) {
            $errors[$field] = "$label gagal disimpan di server.";
            return null;
        }
        return $nama;
    }

    /**
     * Teks multi-baris untuk kop: spasi di tiap baris dirapikan, baris kosong dibuang.
     */
    private static function teksBaris(string $teks): string
    {
        $baris = [];
        foreach (preg_split('/\R/u', $teks) ?: [] as $b) {
            $b = trim((string) preg_replace('/\s+/u', ' ', $b));
            if ($b !== '') {
                $baris[] = $b;
            }
        }
        return implode("\n", $baris);
    }

    /**
     * Pratinjau kop: PDF berisi kop saja, dengan pengaturan yang sudah tersimpan.
     */
    public function pratinjauKop(Request $request): Response
    {
        return PdfService::unduh('pdf/pratinjau_kop', ['judul' => 'Pratinjau Kop'], 'pratinjau-kop.pdf');
    }

    /**
     * Logo pemerintah daerah untuk tampilan di halaman Pengaturan (hanya Admin).
     */
    public function logoPemda(Request $request): Response
    {
        return self::kirimLogo(Pengaturan::get('logo_pemda'));
    }

    /**
     * Menyajikan logo sekolah dari storage/uploads (tidak berada di public/).
     */
    public function logo(Request $request): Response
    {
        return self::kirimLogo(Pengaturan::get('logo_sekolah'));
    }

    private static function kirimLogo(?string $nama): Response
    {
        $file = $nama !== null && preg_match(self::POLA_LOGO, $nama) ? storage_path('uploads/' . $nama) : null;
        if ($file === null || !is_file($file)) {
            return new Response('', 404);
        }
        $mime = str_ends_with($nama, '.png') ? 'image/png' : 'image/jpeg';
        return (new Response((string) file_get_contents($file), 200, [
            'Content-Type'           => $mime,
            'Cache-Control'          => 'public, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]));
    }
}
