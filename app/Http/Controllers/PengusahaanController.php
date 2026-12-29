<?php

namespace App\Http\Controllers;

use App\Enums\PermissionName;
use App\Enums\ReportModule;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Akses 2 — Pengusahaan (Team Leader & Staf) of Operasi, Pemeliharaan and K3:
 * one hub page per menu section (Input, Formulir; no Jadwal) listing
 * the pages registered for it in resources/js/lib/pengusahaan-menus.ts. Each
 * module route file registers `pengusahaan/{section}` with a `module` default.
 * The Laporan Pengusahaan itself is opened only from the module's Laporan
 * page, next to the Laporan Pembangkit.
 */
class PengusahaanController extends Controller
{
    /** @var array<string, string> section key => label, in menu order */
    public const SECTIONS = [
        'input' => 'Input',
        'formulir' => 'Formulir',
    ];

    /** @var array<string, array<string, string>> module key => section key => label replacing SECTIONS */
    private const MODULE_SECTIONS = [
        'operasi' => ['formulir' => 'Berita Acara'],
    ];

    /** @var array<string, string> module key => title */
    private const TITLES = [
        'operasi' => 'Operasi',
        'har' => 'Pemeliharaan',
        'k3' => 'K3 & Keamanan',
    ];

    public function index(Request $request, string $section): Response
    {
        $module = (string) $request->route('module');
        $permission = ReportModule::from($module)->pengusahaanPermission();
        $user = $request->user();
        // Who only fills the inputs opens the Input hub, not the Berita Acara / Formulir: the
        // operators, the Koordinator of the divisi, Harmes & Harlist.
        $inputPermissions = $section !== 'input' ? [] : match ($module) {
            'operasi' => [PermissionName::OperasiPengusahaanInput, PermissionName::OperasiPengusahaanInputAll],
            'har' => PermissionName::harPengusahaanInputs(),
            'k3' => [PermissionName::K3PengusahaanInput],
            default => [],
        };
        $fillsInput = collect($inputPermissions)->contains(fn (PermissionName $p): bool => $user->hasPermissionTo($p));
        abort_unless($permission !== null && ($user->hasPermissionTo($permission) || $fillsInput), 403);

        return Inertia::render('pengusahaan/index', [
            'module' => ['key' => $module, 'title' => self::TITLES[$module]],
            'section' => ['key' => $section, 'title' => self::MODULE_SECTIONS[$module][$section] ?? self::SECTIONS[$section]],
        ]);
    }
}
