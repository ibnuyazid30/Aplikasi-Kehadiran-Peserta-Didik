<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Response;
use App\Core\Session;

/**
 * Kelas dasar controller.
 */
abstract class Controller
{
    protected function view(string $template, array $data = [], ?string $layout = 'layouts/app', int $status = 200): Response
    {
        return view($template, $data, $layout, $status);
    }

    protected function redirect(string $path, array $query = []): Response
    {
        return redirect($path, $query);
    }

    protected function json(mixed $data, int $status = 200): Response
    {
        return Response::json($data, $status);
    }

    /**
     * Redirect kembali dengan pesan error dan input lama (pola Post/Redirect/Get).
     */
    protected function backWithErrors(string $path, array $errors, array $input = [], array $query = []): Response
    {
        Session::flash('_errors', $errors);
        Session::flashInput($input);
        return redirect($path, $query);
    }

    protected function success(string $path, string $message, array $query = []): Response
    {
        Session::alert('success', $message);
        return redirect($path, $query);
    }
}
