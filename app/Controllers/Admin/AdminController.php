<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Models\Semester;

/**
 * Dasar controller modul Admin.
 */
abstract class AdminController extends Controller
{
    /**
     * Semester dari query ?semester= (bawaan: semester aktif / terbaru).
     */
    protected function semesterDipilih(Request $request): ?array
    {
        $id = $request->int('semester');
        if ($id > 0) {
            $semester = Semester::find($id);
            if ($semester === null) {
                throw new HttpException(404, 'Semester tidak ditemukan.');
            }
            return $semester;
        }
        return Semester::bawaan();
    }

    protected function semesterAtau404(int $id): array
    {
        $semester = Semester::find($id);
        if ($semester === null) {
            throw new HttpException(404, 'Semester tidak ditemukan.');
        }
        return $semester;
    }

    /**
     * Tampilan khusus saat belum ada semester sama sekali.
     */
    protected function belumAdaSemester(string $judul): \App\Core\Response
    {
        return $this->view('admin/belum_ada_semester', ['title' => $judul]);
    }
}
