<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Models\AuditLog;
use App\Models\Pengaturan;
use DateTimeZone;
use finfo;

/**
 * Pengaturan Sekolah: identitas & kop, password default, batas edit, ambang keaktifan, zona waktu.
 */
final class PengaturanController extends AdminController
{
    private const LOGO_MAKS_BYTE = 1048576; // 1 MB
    private const LOGO_MIME = ['image/png' => 'png', 'image/jpeg' => 'jpg'];

    public function edit(Request $request): Response
    {
        return $this->view('admin/pengaturan/index', [
            'title'      => 'Pengaturan Sekolah',
            'p'          => Pengaturan::all(),
            'zonaWaktu'  => DateTimeZone::listIdentifiers(DateTimeZone::ASIA),
        ]);
    }

    public function update(Request $request): Response
    {
        $input = [
            'nama_sekolah'        => $request->string('nama_sekolah'),
            'alamat_sekolah'      => $request->string('alamat_sekolah'),
            'kepala_sekolah_nama' => $request->string('kepala_sekolah_nama'),
            'kepala_sekolah_nip'  => preg_replace('/\s+/', '', $request->string('kepala_sekolah_nip')) ?? '',
            'zona_waktu'          => $request->string('zona_waktu'),
            'batas_edit_hari'     => $request->string('batas_edit_hari'),
            'ambang_rajin'        => $request->string('ambang_rajin'),
            'ambang_cukup'        => $request->string('ambang_cukup'),
        ];
        $pwGuru = $request->raw('password_default_guru');
        $pwSek = $request->raw('password_default_sekretaris');
        $errors = [];

        if ($input['nama_sekolah'] === '') {
            $errors['nama_sekolah'] = 'Nama sekolah wajib diisi.';
        }
        if (mb_strlen($input['alamat_sekolah']) > 255) {
            $errors['alamat_sekolah'] = 'Alamat maksimal 255 karakter.';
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

        $logo = $request->file('logo');
        $logoBaru = null;
        if ($logo !== null && ($logo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $logoBaru = $this->validasiLogo($logo, $errors);
        }

        if ($errors !== []) {
            return $this->backWithErrors('/admin/pengaturan', $errors, $input);
        }

        $lama = Pengaturan::all();
        foreach ($input as $key => $value) {
            Pengaturan::set($key, $key === 'batas_edit_hari' || str_starts_with($key, 'ambang') ? (string) (int) $value : $value);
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
        if ($logoBaru !== null) {
            $logoLama = $lama['logo_sekolah'] ?? '';
            Pengaturan::set('logo_sekolah', $logoBaru);
            if ($logoLama !== '' && preg_match('/^logo_[a-f0-9]{32}\.(png|jpg)$/', $logoLama)) {
                @unlink(storage_path('uploads/' . $logoLama));
            }
            $berubah[] = 'logo_sekolah';
        }
        if ($request->string('hapus_logo') === '1' && $logoBaru === null && ($lama['logo_sekolah'] ?? '') !== '') {
            if (preg_match('/^logo_[a-f0-9]{32}\.(png|jpg)$/', $lama['logo_sekolah'])) {
                @unlink(storage_path('uploads/' . $lama['logo_sekolah']));
            }
            Pengaturan::set('logo_sekolah', '');
            $berubah[] = 'logo_sekolah (dihapus)';
        }
        AuditLog::catat('ubah', 'pengaturan', null, null, ['kolom' => $berubah]);
        return $this->success('/admin/pengaturan', 'Pengaturan disimpan.');
    }

    /**
     * Validasi MIME (dari isi file) dan ukuran, lalu simpan dengan nama acak di storage/uploads.
     */
    private function validasiLogo(array $file, array &$errors): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            $errors['logo'] = 'Upload logo gagal. Pastikan ukuran file tidak melebihi 1 MB.';
            return null;
        }
        if ((int) $file['size'] > self::LOGO_MAKS_BYTE) {
            $errors['logo'] = 'Ukuran logo maksimal 1 MB.';
            return null;
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file((string) $file['tmp_name']);
        if (!isset(self::LOGO_MIME[$mime]) || @getimagesize((string) $file['tmp_name']) === false) {
            $errors['logo'] = 'Logo harus berupa gambar PNG atau JPG.';
            return null;
        }
        $nama = 'logo_' . bin2hex(random_bytes(16)) . '.' . self::LOGO_MIME[$mime];
        $dir = storage_path('uploads');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        if (!move_uploaded_file((string) $file['tmp_name'], $dir . '/' . $nama)) {
            $errors['logo'] = 'Logo gagal disimpan di server.';
            return null;
        }
        return $nama;
    }

    /**
     * Menyajikan logo sekolah dari storage/uploads (tidak berada di public/).
     */
    public function logo(Request $request): Response
    {
        $nama = Pengaturan::get('logo_sekolah');
        $file = $nama !== null && preg_match('/^logo_[a-f0-9]{32}\.(png|jpg)$/', $nama) ? storage_path('uploads/' . $nama) : null;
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
