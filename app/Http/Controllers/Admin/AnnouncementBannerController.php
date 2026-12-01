<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ActivityEvent;
use App\Http\Controllers\Controller;
use App\Models\AnnouncementBanner;
use App\Models\Role;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Super Admin management for post-login announcement banners.
 */
class AnnouncementBannerController extends Controller
{
    private const DISPLAY_TIMEZONE = 'Asia/Makassar';

    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): Response
    {
        $this->authorizeSuperAdmin($request);

        $banners = AnnouncementBanner::query()
            ->with('creator:id,name')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get()
            ->map(fn (AnnouncementBanner $banner): array => [
                'id' => $banner->id,
                'title' => $banner->title,
                'content_type' => $banner->content_type,
                'message' => $banner->message,
                'image_url' => $banner->imageUrl(),
                'has_image' => $banner->image_path !== null && $banner->image_path !== '',
                'tone' => $banner->tone,
                'target_roles' => array_values((array) ($banner->target_roles ?? [])),
                'starts_at' => $banner->starts_at?->toIso8601String(),
                'ends_at' => $banner->ends_at?->toIso8601String(),
                'starts_at_input' => $banner->starts_at?->timezone(self::DISPLAY_TIMEZONE)->format('Y-m-d\TH:i') ?? '',
                'ends_at_input' => $banner->ends_at?->timezone(self::DISPLAY_TIMEZONE)->format('Y-m-d\TH:i') ?? '',
                'is_active' => $banner->is_active,
                'sort_order' => $banner->sort_order,
                'is_live_now' => $banner->is_active && $banner->isCurrentlyScheduled(),
                'created_by' => $banner->creator === null ? null : [
                    'id' => $banner->creator->id,
                    'name' => $banner->creator->name,
                ],
                'updated_at' => $banner->updated_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $roles = Role::query()
            ->orderBy('display_name')
            ->get(['name', 'display_name', 'scope'])
            ->map(fn (Role $role): array => [
                'name' => $role->name,
                'display_name' => $role->display_name,
                'scope' => $role->scope->value,
            ])
            ->values()
            ->all();

        return Inertia::render('admin/announcements/index', [
            'banners' => $banners,
            'roles' => $roles,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $validated = $this->validateBanner($request);
        $contentType = (string) $validated['content_type'];
        $message = $this->cleanText($validated['message'] ?? null);

        $this->assertContentRequirements($contentType, $message, $request->hasFile('image'));

        $imagePath = $contentType !== 'text' && $request->hasFile('image')
            ? $request->file('image')->store('announcement-banners', 'local')
            : null;

        $banner = AnnouncementBanner::query()->create([
            'title' => trim((string) $validated['title']),
            'content_type' => $contentType,
            'message' => $contentType === 'image' ? null : $message,
            'image_path' => $imagePath,
            'tone' => (string) $validated['tone'],
            'target_roles' => $this->normalizeTargetRoles($validated['target_roles'] ?? null),
            'starts_at' => $this->parseDateTime($validated['starts_at'] ?? null),
            'ends_at' => $this->parseDateTime($validated['ends_at'] ?? null),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'created_by' => $request->user()?->id,
        ]);

        $this->logger->log(
            ActivityEvent::Created,
            "Menambahkan banner pemberitahuan: {$banner->title}",
            $banner,
            [
                'content_type' => $banner->content_type,
                'tone' => $banner->tone,
                'target_roles' => $banner->target_roles ?? [],
                'is_active' => $banner->is_active,
            ],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Banner pemberitahuan berhasil ditambahkan.']);

        return redirect()->route('admin.announcements.index');
    }

    public function update(Request $request, AnnouncementBanner $banner): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $validated = $this->validateBanner($request, updating: true);
        $contentType = (string) $validated['content_type'];
        $message = $this->cleanText($validated['message'] ?? null);
        $oldPath = $banner->image_path;
        $removeImage = $request->boolean('remove_image');

        $willHaveImage = $contentType !== 'text' && (
            $request->hasFile('image') || (! $removeImage && $oldPath !== null && $oldPath !== '')
        );

        $this->assertContentRequirements($contentType, $message, $willHaveImage);

        if ($contentType === 'text') {
            $newPath = null;
        } elseif ($request->hasFile('image')) {
            $newPath = $request->file('image')->store('announcement-banners', 'local');
        } elseif ($removeImage) {
            $newPath = null;
        } else {
            $newPath = $oldPath;
        }

        $banner->fill([
            'title' => trim((string) $validated['title']),
            'content_type' => $contentType,
            'message' => $contentType === 'image' ? null : $message,
            'image_path' => $newPath,
            'tone' => (string) $validated['tone'],
            'target_roles' => $this->normalizeTargetRoles($validated['target_roles'] ?? null),
            'starts_at' => $this->parseDateTime($validated['starts_at'] ?? null),
            'ends_at' => $this->parseDateTime($validated['ends_at'] ?? null),
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $banner->is_active,
            'sort_order' => (int) ($validated['sort_order'] ?? $banner->sort_order),
        ]);
        $banner->save();
        // Advance updated_at so dismissed sessions see the revised announcement again.
        $banner->touch();

        if ($oldPath !== null && $oldPath !== '' && $oldPath !== $newPath) {
            Storage::disk('local')->delete($oldPath);
        }

        $this->logger->log(
            ActivityEvent::Updated,
            "Memperbarui banner pemberitahuan: {$banner->title}",
            $banner,
            [
                'content_type' => $banner->content_type,
                'tone' => $banner->tone,
                'target_roles' => $banner->target_roles ?? [],
                'is_active' => $banner->is_active,
            ],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Banner pemberitahuan berhasil diperbarui.']);

        return redirect()->route('admin.announcements.index');
    }

    public function toggle(Request $request, AnnouncementBanner $banner): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $banner->is_active = ! $banner->is_active;
        $banner->save();

        $statusLabel = $banner->is_active ? 'diaktifkan' : 'dinonaktifkan';

        $this->logger->log(
            ActivityEvent::Updated,
            "Banner pemberitahuan {$statusLabel}: {$banner->title}",
            $banner,
            ['is_active' => $banner->is_active],
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Banner pemberitahuan {$statusLabel}."]);

        return redirect()->route('admin.announcements.index');
    }

    public function destroy(Request $request, AnnouncementBanner $banner): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $imagePath = $banner->image_path;
        $title = $banner->title;

        $this->logger->log(
            ActivityEvent::Deleted,
            "Menghapus banner pemberitahuan: {$title}",
            $banner,
            ['banner_id' => $banner->id],
        );

        $banner->delete();

        if ($imagePath !== null && $imagePath !== '') {
            Storage::disk('local')->delete($imagePath);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Banner pemberitahuan berhasil dihapus.']);

        return redirect()->route('admin.announcements.index');
    }

    private function authorizeSuperAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->isSuperAdmin() ?? false,
            403,
            'Hanya Super Admin yang dapat mengelola banner pemberitahuan.',
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function validateBanner(Request $request, bool $updating = false): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:150'],
            'content_type' => ['required', 'string', Rule::in(AnnouncementBanner::CONTENT_TYPES)],
            'message' => ['nullable', 'string', 'max:5000'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'tone' => ['required', 'string', Rule::in(AnnouncementBanner::TONES)],
            'target_roles' => ['nullable', 'array'],
            'target_roles.*' => ['string', 'exists:roles,name'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];

        if ($updating) {
            $rules['remove_image'] = ['sometimes', 'boolean'];
        }

        return $request->validate($rules, [
            'title.required' => 'Judul banner wajib diisi.',
            'image.mimes' => 'Gambar banner harus berformat JPG, PNG, atau WEBP.',
            'image.max' => 'Ukuran gambar banner maksimal 5 MB.',
            'ends_at.after_or_equal' => 'Waktu selesai harus sama atau setelah waktu mulai.',
        ]);
    }

    private function assertContentRequirements(string $contentType, ?string $message, bool $hasImage): void
    {
        $errors = [];

        if (in_array($contentType, ['text', 'both'], true) && $message === null) {
            $errors['message'] = 'Teks pemberitahuan wajib diisi untuk jenis konten ini.';
        }

        if (in_array($contentType, ['image', 'both'], true) && ! $hasImage) {
            $errors['image'] = 'Gambar banner wajib diunggah untuk jenis konten ini.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function cleanText(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * @param  array<int, mixed>|null  $roles
     * @return list<string>|null
     */
    private function normalizeTargetRoles(?array $roles): ?array
    {
        if ($roles === null || $roles === []) {
            return null;
        }

        $clean = array_values(array_unique(array_filter(
            $roles,
            static fn (mixed $item): bool => is_string($item) && $item !== '',
        )));

        return $clean === [] ? null : $clean;
    }

    private function parseDateTime(mixed $value): ?Carbon
    {
        $raw = trim((string) ($value ?? ''));
        if ($raw === '') {
            return null;
        }

        return Carbon::parse($raw, self::DISPLAY_TIMEZONE)
            ->timezone(config('app.timezone'));
    }
}
