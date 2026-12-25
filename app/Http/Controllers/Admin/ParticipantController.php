<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ParticipantController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $classroom = trim((string) $request->query('classroom', ''));
        $role = trim((string) $request->query('role', ''));

        $users = User::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%");
                });
            })
            ->when($classroom !== '', fn ($q) => $q->where('classroom', $classroom))
            ->when($role !== '', fn ($q) => $q->where('role', $role))
            ->orderBy('role')
            ->orderBy('classroom')
            ->orderBy('name')
            ->paginate(40)
            ->withQueryString();

        $classrooms = User::query()
            ->whereNotNull('classroom')
            ->where('classroom', '!=', '')
            ->distinct()
            ->orderBy('classroom')
            ->pluck('classroom');

        return view('admin.participants.index', compact('users', 'classrooms', 'search', 'classroom', 'role'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'string', 'max:64', 'alpha_dash', 'unique:users,username'],
            'password' => ['required', 'string', 'min:4', 'max:100'],
            'role' => ['required', Rule::in([User::ROLE_STUDENT, User::ROLE_PROCTOR, User::ROLE_ADMIN])],
            'classroom' => ['nullable', 'string', 'max:64'],
        ]);

        User::query()->create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'password' => $validated['password'],
            'role' => $validated['role'],
            'classroom' => $validated['classroom'] ?? null,
            'is_active' => true,
        ]);

        return back()->with('status', "Akun {$validated['username']} berhasil ditambahkan.");
    }

    public function update(Request $request, User $participant): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'classroom' => ['nullable', 'string', 'max:64'],
            'role' => ['required', Rule::in([User::ROLE_STUDENT, User::ROLE_PROCTOR, User::ROLE_ADMIN])],
            'password' => ['nullable', 'string', 'min:4', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $payload = [
            'name' => $validated['name'],
            'classroom' => $validated['classroom'] ?? null,
            'role' => $validated['role'],
            'is_active' => $request->boolean('is_active'),
        ];

        if (! empty($validated['password'])) {
            $payload['password'] = $validated['password'];
        }

        $participant->update($payload);

        return back()->with('status', "Akun {$participant->username} berhasil diperbarui.");
    }

    public function destroy(User $participant): RedirectResponse
    {
        if ((int) $participant->id === (int) auth()->id()) {
            return back()->withErrors(['user' => 'Anda tidak bisa menghapus akun sendiri.']);
        }
        $participant->delete();
        return back()->with('status', 'Akun berhasil dihapus.');
    }

    /**
     * High-speed bulk CSV import (handles 1,000+ students in seconds with chunked upsert).
     */
    public function importCsv(Request $request): RedirectResponse
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $handle = fopen($request->file('csv_file')->getRealPath(), 'r');
        if (! $handle) {
            return back()->withErrors(['csv_file' => 'File CSV tidak dapat dibaca.']);
        }

        $header = fgetcsv($handle);
        if (! $header) {
            fclose($handle);
            return back()->withErrors(['csv_file' => 'File CSV kosong.']);
        }
        $header = array_map(fn ($h) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $header);

        $rows = [];
        $now = now();
        $passwordCache = [];

        while (($line = fgetcsv($handle)) !== false) {
            if (count($line) < 2 || trim(implode('', $line)) === '') {
                continue;
            }
            $assoc = [];
            foreach ($header as $i => $col) {
                $assoc[$col] = isset($line[$i]) ? trim((string) $line[$i]) : '';
            }
            $username = $assoc['username'] ?? '';
            $name = $assoc['name'] ?? '';
            if ($username === '' || $name === '') {
                continue;
            }

            $plain = $assoc['password'] !== '' ? $assoc['password'] : $username;
            // Reuse hash for identical default passwords so 1,000-row imports finish rapidly
            $passwordCache[$plain] ??= Hash::make($plain);

            $role = in_array($assoc['role'] ?? 'student', [User::ROLE_STUDENT, User::ROLE_PROCTOR, User::ROLE_ADMIN], true)
                ? ($assoc['role'] ?: User::ROLE_STUDENT)
                : User::ROLE_STUDENT;

            $rows[] = [
                'name' => $name,
                'username' => $username,
                'email' => ! empty($assoc['email']) ? $assoc['email'] : null,
                'password' => $passwordCache[$plain],
                'role' => $role,
                'classroom' => $assoc['classroom'] !== '' ? $assoc['classroom'] : null,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        fclose($handle);

        foreach (array_chunk($rows, 250) as $chunk) {
            User::query()->upsert(
                $chunk,
                ['username'],
                ['name', 'classroom', 'role', 'password', 'is_active', 'updated_at']
            );
        }

        $count = count($rows);
        return back()->with('status', "{$count} peserta berhasil diimpor / diperbarui.");
    }

    public function downloadTemplate(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['username', 'name', 'classroom', 'password', 'role']);
            fputcsv($out, ['20260001', 'Budi Santoso', 'XII-IPA-1', 'cbt12345', 'student']);
            fputcsv($out, ['20260002', 'Siti Aminah', 'XII-IPA-1', 'cbt12345', 'student']);
            fclose($out);
        }, 'template-peserta-cbt.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
