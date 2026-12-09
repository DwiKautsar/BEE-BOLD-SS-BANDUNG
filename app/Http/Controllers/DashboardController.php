<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\AgeProgram;
use App\Models\Faq;
use App\Models\Gallery;
use App\Models\News;
use App\Models\NewsCategory;
use App\Models\RegistrationFee;
use App\Models\TrainingSchedule;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('dashboard.index', [
            'stats' => [
                'news_total' => News::count(),
                'news_published' => News::where('is_published', true)->count(),
                'categories' => NewsCategory::count(),
                'galleries' => Gallery::count(),
                'galleries_home' => Gallery::where('is_highlighted_on_home', true)->count(),
                'programs' => AgeProgram::where('is_active', true)->count(),
                'schedules' => TrainingSchedule::count(),
                'faqs' => Faq::where('is_active', true)->count(),
                'fees' => RegistrationFee::where('is_active', true)->count(),
                'editors' => User::where('role', UserRole::Editor)->count(),
            ],
            'latestNews' => News::with(['category', 'author'])->orderByDesc('created_at')->limit(5)->get(),
            'latestGalleries' => Gallery::with('uploader')->orderByDesc('created_at')->limit(6)->get(),
        ]);
    }

    // =========================================================================
    // BERITA (Admin & Editor)
    // =========================================================================

    public function newsIndex(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $categoryId = $request->integer('category_id') ?: null;
        $ageFilter = $request->integer('age') ?: null;
        if ($ageFilter !== null && ($ageFilter < 7 || $ageFilter > 20)) {
            $ageFilter = null;
        }

        $news = News::query()
            ->with(['category', 'author'])
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->when($ageFilter, fn ($q) => $q->whereJsonContains('age_categories', $ageFilter))
            ->when($search !== '', function ($q) use ($search) {
                $term = '%'.addcslashes($search, '\\%_').'%';
                $q->where(fn ($inner) => $inner
                    ->where('title', 'like', $term)
                    ->orWhere('lead_paragraph', 'like', $term));
            })
            ->orderByDesc('is_featured')
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        return view('dashboard.news.index', [
            'news' => $news,
            'categories' => NewsCategory::orderBy('name')->get(),
            'availableAges' => News::AVAILABLE_AGES,
            'search' => $search,
            'activeCategoryId' => $categoryId,
            'activeAge' => $ageFilter,
        ]);
    }

    public function newsCreate(): View
    {
        return view('dashboard.news.form', [
            'article' => new News([
                'age_categories' => [],
                'is_published' => true,
                'is_featured' => false,
                'published_at' => now(),
            ]),
            'categories' => NewsCategory::orderBy('name')->get(),
            'availableAges' => News::AVAILABLE_AGES,
            'isEdit' => false,
        ]);
    }

    public function newsStore(Request $request): RedirectResponse
    {
        $validated = $this->validateNews($request);
        $thumbnailPath = $this->resolveUploadedOrUrlImage($request, 'thumbnail_file', 'thumbnail_url', 'news');

        if ($thumbnailPath === null) {
            throw ValidationException::withMessages([
                'thumbnail_file' => 'Unggah berkas foto utama atau masukkan URL gambar yang valid.',
            ]);
        }

        if ($validated['is_featured']) {
            News::where('is_featured', true)->update(['is_featured' => false]);
        }

        $article = new News([
            'category_id' => $validated['category_id'],
            'age_categories' => $validated['age_categories'],
            'title' => $validated['title'],
            'slug' => $this->uniqueNewsSlug($validated['title']),
            'lead_paragraph' => $validated['lead_paragraph'],
            'content' => $validated['content'],
            'thumbnail_path' => $thumbnailPath,
            'is_featured' => $validated['is_featured'],
            'is_published' => $validated['is_published'],
            'published_at' => $validated['published_at'],
        ]);
        $article->author_id = (int) $request->user()->id;
        $article->save();

        return redirect()->route('dashboard.news.index')->with('status', 'Berita berhasil ditambahkan.');
    }

    public function newsEdit(News $news): View
    {
        return view('dashboard.news.form', [
            'article' => $news,
            'categories' => NewsCategory::orderBy('name')->get(),
            'availableAges' => News::AVAILABLE_AGES,
            'isEdit' => true,
        ]);
    }

    public function newsUpdate(Request $request, News $news): RedirectResponse
    {
        $validated = $this->validateNews($request, $news);
        $thumbnailPath = $this->resolveUploadedOrUrlImage(
            $request,
            'thumbnail_file',
            'thumbnail_url',
            'news',
            $news->thumbnail_path,
        );

        if ($validated['is_featured'] && ! $news->is_featured) {
            News::where('is_featured', true)->whereKeyNot($news->getKey())->update(['is_featured' => false]);
        }

        $slug = $news->title !== $validated['title']
            ? $this->uniqueNewsSlug($validated['title'], $news->id)
            : $news->slug;

        $news->fill([
            'category_id' => $validated['category_id'],
            'age_categories' => $validated['age_categories'],
            'title' => $validated['title'],
            'slug' => $slug,
            'lead_paragraph' => $validated['lead_paragraph'],
            'content' => $validated['content'],
            'thumbnail_path' => $thumbnailPath,
            'is_featured' => $validated['is_featured'],
            'is_published' => $validated['is_published'],
            'published_at' => $validated['published_at'],
        ])->save();

        return redirect()->route('dashboard.news.index')->with('status', 'Berita berhasil diperbarui.');
    }

    public function newsDestroy(News $news): RedirectResponse
    {
        $news->delete();

        return redirect()->route('dashboard.news.index')->with('status', 'Berita berhasil dihapus.');
    }

    // =========================================================================
    // KATEGORI BERITA (Admin & Editor)
    // =========================================================================

    public function categoriesIndex(): View
    {
        return view('dashboard.categories.index', [
            'categories' => NewsCategory::withCount('news')->orderBy('id')->get(),
        ]);
    }

    public function categoriesStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
        ], [
            'name.required' => 'Nama kategori wajib diisi.',
        ]);

        $slug = Str::slug($validated['name']);
        if ($slug === '' || NewsCategory::where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                'name' => 'Kategori dengan nama/slug tersebut sudah ada.',
            ]);
        }

        NewsCategory::create([
            'name' => trim($validated['name']),
            'slug' => $slug,
        ]);

        return redirect()->route('dashboard.categories.index')->with('status', 'Kategori berita berhasil ditambahkan.');
    }

    public function categoriesUpdate(Request $request, NewsCategory $category): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:50'],
        ]);

        $slug = Str::slug($validated['name']);
        if ($slug === '' || NewsCategory::where('slug', $slug)->whereKeyNot($category->getKey())->exists()) {
            throw ValidationException::withMessages([
                'name' => 'Kategori dengan nama/slug tersebut sudah digunakan.',
            ]);
        }

        $category->update([
            'name' => trim($validated['name']),
            'slug' => $slug,
        ]);

        return redirect()->route('dashboard.categories.index')->with('status', 'Kategori berita berhasil diperbarui.');
    }

    public function categoriesDestroy(NewsCategory $category): RedirectResponse
    {
        if ($category->news()->exists()) {
            return redirect()
                ->route('dashboard.categories.index')
                ->with('error', 'Kategori tidak dapat dihapus karena masih digunakan oleh artikel berita.');
        }

        $category->delete();

        return redirect()->route('dashboard.categories.index')->with('status', 'Kategori berita berhasil dihapus.');
    }

    // =========================================================================
    // GALERI (Admin & Editor)
    // =========================================================================

    public function galleriesIndex(): View
    {
        return view('dashboard.galleries.index', [
            'galleries' => Gallery::with('uploader')
                ->orderByDesc('is_highlighted_on_home')
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->paginate(12),
        ]);
    }

    public function galleriesCreate(): View
    {
        return view('dashboard.galleries.form', [
            'gallery' => new Gallery([
                'media_type' => Gallery::MEDIA_IMAGE,
                'grid_ratio' => 'landscape',
                'is_highlighted_on_home' => false,
            ]),
            'isEdit' => false,
        ]);
    }

    public function galleriesStore(Request $request): RedirectResponse
    {
        $validated = $this->validateGallery($request);
        $mediaPath = $this->resolveGalleryMedia($request, $validated['media_type']);

        if ($mediaPath === null) {
            $errorKey = $validated['media_type'] === Gallery::MEDIA_VIDEO ? 'video_file' : 'image_file';
            $errorMsg = $validated['media_type'] === Gallery::MEDIA_VIDEO
                ? 'Unggah berkas video (MP4/WebM) atau masukkan URL video yang valid.'
                : 'Unggah berkas foto galeri atau masukkan URL gambar yang valid.';

            throw ValidationException::withMessages([$errorKey => $errorMsg]);
        }

        $gallery = new Gallery([
            'title' => $validated['title'],
            'caption' => $validated['caption'],
            'image_path' => $mediaPath,
            'media_type' => $validated['media_type'],
            'grid_ratio' => $validated['grid_ratio'],
            'is_highlighted_on_home' => $validated['is_highlighted_on_home'],
        ]);
        $gallery->uploaded_by = (int) $request->user()->id;
        $gallery->save();

        return redirect()->route('dashboard.galleries.index')->with('status', 'Media galeri berhasil ditambahkan.');
    }

    public function galleriesEdit(Gallery $gallery): View
    {
        return view('dashboard.galleries.form', [
            'gallery' => $gallery,
            'isEdit' => true,
        ]);
    }

    public function galleriesUpdate(Request $request, Gallery $gallery): RedirectResponse
    {
        $validated = $this->validateGallery($request, $gallery);
        $mediaPath = $this->resolveGalleryMedia($request, $validated['media_type'], $gallery);

        if ($mediaPath === null) {
            $errorKey = $validated['media_type'] === Gallery::MEDIA_VIDEO ? 'video_file' : 'image_file';
            $errorMsg = $validated['media_type'] === Gallery::MEDIA_VIDEO
                ? 'Unggah berkas video (MP4/WebM) atau masukkan URL video yang valid.'
                : 'Unggah berkas foto galeri atau masukkan URL gambar yang valid.';

            throw ValidationException::withMessages([$errorKey => $errorMsg]);
        }

        $gallery->fill([
            'title' => $validated['title'],
            'caption' => $validated['caption'],
            'image_path' => $mediaPath,
            'media_type' => $validated['media_type'],
            'grid_ratio' => $validated['grid_ratio'],
            'is_highlighted_on_home' => $validated['is_highlighted_on_home'],
        ])->save();

        return redirect()->route('dashboard.galleries.index')->with('status', 'Media galeri berhasil diperbarui.');
    }

    public function galleriesDestroy(Gallery $gallery): RedirectResponse
    {
        $gallery->delete();

        return redirect()->route('dashboard.galleries.index')->with('status', 'Foto galeri berhasil dihapus.');
    }

    // =========================================================================
    // PROGRAM USIA (Khusus Admin)
    // =========================================================================

    public function programsIndex(): View
    {
        return view('dashboard.programs.index', [
            'programs' => AgeProgram::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function programsCreate(): View
    {
        return view('dashboard.programs.form', [
            'program' => new AgeProgram([
                'category_group' => 'Grassroot',
                'sort_order' => $this->nextAvailableSortOrder(AgeProgram::class),
                'is_active' => true,
            ]),
            'usedSortOrders' => AgeProgram::pluck('sort_order')->map(fn ($v) => (int) $v)->values()->all(),
            'isEdit' => false,
        ]);
    }

    public function programsStore(Request $request): RedirectResponse
    {
        $validated = $this->validateProgram($request);
        $imagePath = $this->resolveUploadedOrUrlImage($request, 'image_file', 'image_url', 'programs');

        if ($imagePath === null) {
            throw ValidationException::withMessages([
                'image_file' => 'Unggah berkas foto program atau masukkan URL gambar yang valid.',
            ]);
        }

        AgeProgram::create($validated + ['image_path' => $imagePath]);

        return redirect()->route('dashboard.programs.index')->with('status', 'Program usia berhasil ditambahkan.');
    }

    public function programsEdit(AgeProgram $program): View
    {
        return view('dashboard.programs.form', [
            'program' => $program,
            'usedSortOrders' => AgeProgram::whereKeyNot($program->id)->pluck('sort_order')->map(fn ($v) => (int) $v)->values()->all(),
            'isEdit' => true,
        ]);
    }

    public function programsUpdate(Request $request, AgeProgram $program): RedirectResponse
    {
        $validated = $this->validateProgram($request, $program);
        $imagePath = $this->resolveUploadedOrUrlImage(
            $request,
            'image_file',
            'image_url',
            'programs',
            $program->image_path,
        );

        $program->update($validated + ['image_path' => $imagePath]);

        return redirect()->route('dashboard.programs.index')->with('status', 'Program usia berhasil diperbarui.');
    }

    public function programsDestroy(AgeProgram $program): RedirectResponse
    {
        $program->delete();

        return redirect()->route('dashboard.programs.index')->with('status', 'Program usia berhasil dihapus.');
    }

    // =========================================================================
    // JADWAL LATIHAN (Khusus Admin)
    // =========================================================================

    public function schedulesIndex(): View
    {
        return view('dashboard.schedules.index', [
            'schedulesByDay' => TrainingSchedule::with('ageProgram')
                ->leftJoin('age_programs', 'age_programs.id', '=', 'training_schedules.age_program_id')
                ->select('training_schedules.*')
                ->orderByRaw('age_programs.sort_order IS NULL')
                ->orderBy('age_programs.sort_order')
                ->orderBy('training_schedules.id')
                ->get()
                ->groupBy('day_of_week'),
            'days' => array_keys(TrainingSchedule::DAYS),
        ]);
    }

    public function schedulesCreate(): View
    {
        return view('dashboard.schedules.form', [
            'schedule' => new TrainingSchedule([
                'day_of_week' => 'Senin',
                'time_slot' => '16:00 – 18:00',
                'activity_type' => 'Grassroot',
            ]),
            'programs' => AgeProgram::orderBy('sort_order')->get(),
            'days' => array_keys(TrainingSchedule::DAYS),
            'activityTypes' => TrainingSchedule::ACTIVITY_TYPES,
            'isEdit' => false,
        ]);
    }

    public function schedulesStore(Request $request): RedirectResponse
    {
        $validated = $this->validateSchedule($request);
        TrainingSchedule::create($validated);

        return redirect()->route('dashboard.schedules.index')->with('status', 'Jadwal latihan berhasil ditambahkan.');
    }

    public function schedulesEdit(TrainingSchedule $schedule): View
    {
        return view('dashboard.schedules.form', [
            'schedule' => $schedule,
            'programs' => AgeProgram::orderBy('sort_order')->get(),
            'days' => array_keys(TrainingSchedule::DAYS),
            'activityTypes' => TrainingSchedule::ACTIVITY_TYPES,
            'isEdit' => true,
        ]);
    }

    public function schedulesUpdate(Request $request, TrainingSchedule $schedule): RedirectResponse
    {
        $validated = $this->validateSchedule($request);
        $schedule->update($validated);

        return redirect()->route('dashboard.schedules.index')->with('status', 'Jadwal latihan berhasil diperbarui.');
    }

    public function schedulesDestroy(TrainingSchedule $schedule): RedirectResponse
    {
        $schedule->delete();

        return redirect()->route('dashboard.schedules.index')->with('status', 'Jadwal latihan berhasil dihapus.');
    }

    // =========================================================================
    // FAQ (Khusus Admin)
    // =========================================================================

    public function faqsIndex(): View
    {
        return view('dashboard.faqs.index', [
            'faqs' => Faq::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function faqsCreate(): View
    {
        return view('dashboard.faqs.form', [
            'faq' => new Faq([
                'sort_order' => $this->nextAvailableSortOrder(Faq::class),
                'is_active' => true,
            ]),
            'usedSortOrders' => Faq::pluck('sort_order')->map(fn ($v) => (int) $v)->values()->all(),
            'isEdit' => false,
        ]);
    }

    public function faqsStore(Request $request): RedirectResponse
    {
        $validated = $this->validateFaq($request);
        Faq::create($validated);

        return redirect()->route('dashboard.faqs.index')->with('status', 'Item FAQ berhasil ditambahkan.');
    }

    public function faqsEdit(Faq $faq): View
    {
        return view('dashboard.faqs.form', [
            'faq' => $faq,
            'usedSortOrders' => Faq::whereKeyNot($faq->id)->pluck('sort_order')->map(fn ($v) => (int) $v)->values()->all(),
            'isEdit' => true,
        ]);
    }

    public function faqsUpdate(Request $request, Faq $faq): RedirectResponse
    {
        $validated = $this->validateFaq($request, $faq);
        $faq->update($validated);

        return redirect()->route('dashboard.faqs.index')->with('status', 'Item FAQ berhasil diperbarui.');
    }

    public function faqsDestroy(Faq $faq): RedirectResponse
    {
        $faq->delete();

        return redirect()->route('dashboard.faqs.index')->with('status', 'Item FAQ berhasil dihapus.');
    }

    // =========================================================================
    // BIAYA PENDAFTARAN (Khusus Admin)
    // =========================================================================

    public function feesIndex(): View
    {
        return view('dashboard.fees.index', [
            'fees' => RegistrationFee::orderBy('sort_order')->orderBy('id')->get(),
        ]);
    }

    public function feesCreate(): View
    {
        return view('dashboard.fees.form', [
            'fee' => new RegistrationFee([
                'fee_type' => RegistrationFee::TYPE_MONTHLY,
                'sort_order' => $this->nextAvailableSortOrder(RegistrationFee::class),
                'is_active' => true,
            ]),
            'usedSortOrders' => RegistrationFee::pluck('sort_order')->map(fn ($v) => (int) $v)->values()->all(),
            'isEdit' => false,
        ]);
    }

    public function feesStore(Request $request): RedirectResponse
    {
        $validated = $this->validateFee($request);
        RegistrationFee::create($validated);

        return redirect()->route('dashboard.fees.index')->with('status', 'Komponen biaya pendaftaran berhasil ditambahkan.');
    }

    public function feesEdit(RegistrationFee $fee): View
    {
        return view('dashboard.fees.form', [
            'fee' => $fee,
            'usedSortOrders' => RegistrationFee::whereKeyNot($fee->id)->pluck('sort_order')->map(fn ($v) => (int) $v)->values()->all(),
            'isEdit' => true,
        ]);
    }

    public function feesUpdate(Request $request, RegistrationFee $fee): RedirectResponse
    {
        $validated = $this->validateFee($request, $fee);
        $fee->update($validated);

        return redirect()->route('dashboard.fees.index')->with('status', 'Komponen biaya pendaftaran berhasil diperbarui.');
    }

    public function feesDestroy(RegistrationFee $fee): RedirectResponse
    {
        $fee->delete();

        return redirect()->route('dashboard.fees.index')->with('status', 'Komponen biaya pendaftaran berhasil dihapus.');
    }

    // =========================================================================
    // KELOLA EDITOR (Khusus Admin)
    // =========================================================================

    public function editorsIndex(): View
    {
        return view('dashboard.editors.index', [
            'editors' => User::query()
                ->where('role', UserRole::Editor)
                ->withCount(['news', 'galleries'])
                ->orderByDesc('created_at')
                ->orderBy('id')
                ->get(),
        ]);
    }

    public function editorsCreate(): View
    {
        return view('dashboard.editors.form', [
            'editor' => new User,
            'isEdit' => false,
        ]);
    }

    public function editorsStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:100', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255', 'confirmed'],
        ], [
            'name.required' => 'Nama lengkap editor wajib diisi.',
            'email.required' => 'Alamat email editor wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Alamat email ini sudah terdaftar.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        $editor = new User([
            'name' => trim($validated['name']),
            'email' => Str::lower(trim($validated['email'])),
            'password' => $validated['password'],
        ]);
        $editor->forceFill([
            'role' => UserRole::Editor,
            'email_verified_at' => now(),
        ])->save();

        return redirect()->route('dashboard.editors.index')->with('status', 'Akun editor baru berhasil ditambahkan.');
    }

    public function editorsEdit(User $editor): View
    {
        abort_unless($editor->isEditor(), 404);

        return view('dashboard.editors.form', [
            'editor' => $editor,
            'isEdit' => true,
        ]);
    }

    public function editorsUpdate(Request $request, User $editor): RedirectResponse
    {
        abort_unless($editor->isEditor(), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:100', Rule::unique('users', 'email')->ignore($editor->id)],
            'password' => ['nullable', 'string', 'min:8', 'max:255', 'confirmed'],
        ], [
            'name.required' => 'Nama lengkap editor wajib diisi.',
            'email.required' => 'Alamat email editor wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Alamat email ini sudah digunakan oleh akun lain.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $editor->name = trim($validated['name']);
        $editor->email = Str::lower(trim($validated['email']));

        if (! empty($validated['password'])) {
            $editor->password = $validated['password'];
        }

        $editor->save();

        return redirect()->route('dashboard.editors.index')->with('status', 'Data akun editor berhasil diperbarui.');
    }

    public function editorsDestroy(Request $request, User $editor): RedirectResponse
    {
        abort_unless($editor->isEditor(), 404);

        DB::transaction(function () use ($request, $editor) {
            $adminId = (int) $request->user()->id;
            News::where('author_id', $editor->id)->update(['author_id' => $adminId]);
            Gallery::where('uploaded_by', $editor->id)->update(['uploaded_by' => $adminId]);
            $editor->delete();
        });

        return redirect()->route('dashboard.editors.index')->with('status', 'Akun editor berhasil dihapus.');
    }

    // =========================================================================
    // PENGATURAN PROFIL (Admin & Editor)
    // =========================================================================

    public function profileEdit(Request $request): View
    {
        return view('dashboard.profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function profileUpdate(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->id)],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Alamat email ini sudah digunakan oleh akun lain.',
        ]);

        $user->update([
            'name' => trim($validated['name']),
            'email' => Str::lower(trim($validated['email'])),
        ]);

        return redirect()->route('dashboard.profile.edit')->with('status', 'Profil dan alamat email berhasil diperbarui.');
    }

    // =========================================================================
    // PRIVATE VALIDATORS & HELPERS
    // =========================================================================

    /**
     * @return array<string, mixed>
     */
    private function validateNews(Request $request, ?News $existing = null): array
    {
        $validated = $request->validate([
            'category_id' => ['nullable', 'integer', 'exists:news_categories,id', 'required_without:age_categories'],
            'age_categories' => ['nullable', 'array', 'required_without:category_id'],
            'age_categories.*' => ['integer', 'between:7,20'],
            'title' => ['required', 'string', 'max:200'],
            'lead_paragraph' => ['required', 'string', 'max:1000'],
            'content' => ['required', 'string'],
            'thumbnail_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'thumbnail_url' => ['nullable', 'string', 'max:255'],
        ], [
            'category_id.required_without' => 'Pilih minimal satu kategori (Kategori Umur U7–U20 atau Kategori Custom).',
            'age_categories.required_without' => 'Pilih minimal satu kategori (Kategori Umur U7–U20 atau Kategori Custom).',
            'age_categories.array' => 'Format kategori umur tidak valid.',
            'age_categories.*.between' => 'Pilihan kategori umur harus berada antara U7 hingga U20.',
            'title.required' => 'Judul berita wajib diisi.',
            'lead_paragraph.required' => 'Paragraf pembuka (ringkasan) wajib diisi.',
            'content.required' => 'Isi lengkap artikel berita wajib diisi.',
            'thumbnail_file.image' => 'Berkas yang diunggah harus berupa gambar.',
            'thumbnail_file.mimes' => 'Format gambar harus JPG, JPEG, PNG, atau WEBP.',
            'thumbnail_file.max' => 'Ukuran berkas gambar maksimal 4 MB.',
        ]);

        $ages = array_values(array_unique(array_map('intval', $validated['age_categories'] ?? [])));
        sort($ages);

        $isPublished = $request->boolean('is_published');
        $publishedAt = $existing?->published_at ?? now();

        return [
            'category_id' => ! empty($validated['category_id']) ? (int) $validated['category_id'] : null,
            'age_categories' => $ages !== [] ? $ages : null,
            'title' => trim($validated['title']),
            'lead_paragraph' => trim($validated['lead_paragraph']),
            'content' => trim($validated['content']),
            'is_featured' => $request->boolean('is_featured'),
            'is_published' => $isPublished,
            'published_at' => $publishedAt,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateGallery(Request $request, ?Gallery $existing = null): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'caption' => ['nullable', 'string', 'max:255'],
            'media_type' => ['required', Rule::in([Gallery::MEDIA_IMAGE, Gallery::MEDIA_VIDEO])],
            'grid_ratio' => ['required', Rule::in(['landscape', 'portrait', 'square'])],
            'image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'image_url' => ['nullable', 'string', 'max:255'],
            'video_file' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm', 'mimes:mp4,webm', 'max:15360'],
            'video_url' => ['nullable', 'string', 'max:255'],
        ], [
            'title.required' => 'Judul momen dokumentasi wajib diisi.',
            'media_type.required' => 'Tipe media galeri wajib dipilih.',
            'grid_ratio.required' => 'Rasio grid foto/video wajib dipilih.',
            'image_file.image' => 'Berkas foto harus berupa gambar.',
            'image_file.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'image_file.max' => 'Ukuran berkas foto maksimal 4 MB.',
            'video_file.file' => 'Berkas video yang diunggah tidak valid.',
            'video_file.mimetypes' => 'Format video yang didukung hanya MP4 atau WebM.',
            'video_file.mimes' => 'Format video harus berakhiran .mp4 atau .webm.',
            'video_file.max' => 'Ukuran berkas video maksimal 15 MB agar pemuatan halaman tetap ringan.',
        ]);

        return [
            'title' => trim($validated['title']),
            'caption' => isset($validated['caption']) ? trim((string) $validated['caption']) : null,
            'media_type' => $validated['media_type'],
            'grid_ratio' => $validated['grid_ratio'],
            'is_highlighted_on_home' => $request->boolean('is_highlighted_on_home'),
        ];
    }

    private function resolveGalleryMedia(Request $request, string $mediaType, ?Gallery $existing = null): ?string
    {
        if ($mediaType === Gallery::MEDIA_VIDEO) {
            if ($request->hasFile('video_file')) {
                /** @var UploadedFile $file */
                $file = $request->file('video_file');
                $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'mp4');
                $safeExtension = in_array($extension, ['mp4', 'webm'], true) ? $extension : 'mp4';
                $filename = Str::uuid()->toString().'.'.$safeExtension;
                $targetDir = public_path('videos/uploads/galleries');

                if (! is_dir($targetDir)) {
                    mkdir($targetDir, 0755, true);
                }

                $file->move($targetDir, $filename);

                return 'videos/uploads/galleries/'.$filename;
            }

            $rawVideoUrl = trim((string) $request->input('video_url', ''));
            if ($rawVideoUrl !== '') {
                if (Str::startsWith($rawVideoUrl, ['https://', 'http://', 'videos/'])) {
                    return $rawVideoUrl;
                }

                throw ValidationException::withMessages([
                    'video_url' => 'URL video harus diawali https://, http://, atau path lokal videos/.',
                ]);
            }

            return $existing && $existing->isVideo() ? $existing->image_path : null;
        }

        $fallbackImage = $existing && ! $existing->isVideo() ? $existing->image_path : null;

        return $this->resolveUploadedOrUrlImage($request, 'image_file', 'image_url', 'galleries', $fallbackImage);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateProgram(Request $request, ?AgeProgram $existing = null): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'category_group' => ['required', Rule::in(['Grassroot', 'Youth'])],
            'age_range' => ['required', 'string', 'max:50'],
            'coach_name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:1000'],
            'sort_order' => [
                'required',
                'integer',
                'min:1',
                'max:999',
                Rule::unique('age_programs', 'sort_order')->ignore($existing?->id),
            ],
            'image_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'image_url' => ['nullable', 'string', 'max:255'],
        ], [
            'sort_order.unique' => 'Nomor urutan tampil ini sudah digunakan oleh program usia lain. Silakan pilih nomor urutan yang berbeda.',
            'sort_order.min' => 'Nomor urutan tampil minimal 1.',
        ]);

        return [
            'title' => trim($validated['title']),
            'category_group' => $validated['category_group'],
            'age_range' => trim($validated['age_range']),
            'coach_name' => trim($validated['coach_name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : '',
            'sort_order' => (int) $validated['sort_order'],
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSchedule(Request $request): array
    {
        $validated = $request->validate([
            'age_program_id' => ['nullable', 'integer', 'exists:age_programs,id'],
            'day_of_week' => ['required', Rule::in(array_keys(TrainingSchedule::DAYS))],
            'time_slot' => ['required', 'string', 'max:50'],
            'target_category' => ['required', 'string', 'max:100'],
            'activity_type' => ['required', Rule::in(TrainingSchedule::ACTIVITY_TYPES)],
            'coach_name' => ['required', 'string', 'max:150'],
        ]);

        return [
            'age_program_id' => ! empty($validated['age_program_id']) ? (int) $validated['age_program_id'] : null,
            'day_of_week' => $validated['day_of_week'],
            'time_slot' => trim($validated['time_slot']),
            'target_category' => trim($validated['target_category']),
            'activity_type' => $validated['activity_type'],
            'coach_name' => trim($validated['coach_name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateFaq(Request $request, ?Faq $existing = null): array
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:255'],
            'answer' => ['required', 'string', 'max:3000'],
            'sort_order' => [
                'required',
                'integer',
                'min:1',
                'max:999',
                Rule::unique('faqs', 'sort_order')->ignore($existing?->id),
            ],
        ], [
            'sort_order.unique' => 'Nomor urutan tampil ini sudah digunakan oleh pertanyaan FAQ lain. Silakan pilih nomor urutan yang berbeda.',
            'sort_order.min' => 'Nomor urutan tampil minimal 1.',
        ]);

        return [
            'question' => trim($validated['question']),
            'answer' => trim($validated['answer']),
            'sort_order' => (int) $validated['sort_order'],
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validateFee(Request $request, ?RegistrationFee $existing = null): array
    {
        $validated = $request->validate([
            'label' => ['required', 'string', 'max:100'],
            'amount_text' => ['required', 'string', 'max:100'],
            'fee_type' => ['required', Rule::in([RegistrationFee::TYPE_ONE_TIME, RegistrationFee::TYPE_MONTHLY])],
            'sort_order' => [
                'required',
                'integer',
                'min:1',
                'max:999',
                Rule::unique('registration_fees', 'sort_order')->ignore($existing?->id),
            ],
        ], [
            'sort_order.unique' => 'Nomor urutan tampil ini sudah digunakan oleh komponen biaya lain. Silakan pilih nomor urutan yang berbeda.',
            'sort_order.min' => 'Nomor urutan tampil minimal 1.',
        ]);

        return [
            'label' => trim($validated['label']),
            'amount_text' => trim($validated['amount_text']),
            'fee_type' => $validated['fee_type'],
            'sort_order' => (int) $validated['sort_order'],
            'is_active' => $request->boolean('is_active'),
        ];
    }

    private function nextAvailableSortOrder(string $modelClass): int
    {
        $usedOrders = array_flip(
            $modelClass::query()
                ->pluck('sort_order')
                ->map(fn ($value): int => (int) $value)
                ->filter(fn (int $value): bool => $value >= 1)
                ->all()
        );

        $candidate = 1;
        while (isset($usedOrders[$candidate])) {
            $candidate++;
        }

        return $candidate;
    }

    /**
     * Stores an uploaded image under public/images/uploads/{folder} with a random UUID filename
     * or validates an external https/http/local image path.
     */
    private function resolveUploadedOrUrlImage(
        Request $request,
        string $fileKey,
        string $urlKey,
        string $folder,
        ?string $fallback = null,
    ): ?string {
        if ($request->hasFile($fileKey)) {
            /** @var UploadedFile $file */
            $file = $request->file($fileKey);
            $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
            $safeExtension = in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true) ? $extension : 'jpg';
            $filename = Str::uuid()->toString().'.'.$safeExtension;
            $targetDir = public_path('images/uploads/'.$folder);

            if (! is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }

            $file->move($targetDir, $filename);

            return 'images/uploads/'.$folder.'/'.$filename;
        }

        $rawUrl = trim((string) $request->input($urlKey, ''));
        if ($rawUrl !== '') {
            if (Str::startsWith($rawUrl, ['https://', 'http://', 'images/'])) {
                return $rawUrl;
            }

            throw ValidationException::withMessages([
                $urlKey => 'URL gambar harus diawali https://, http://, atau path lokal images/.',
            ]);
        }

        return $fallback;
    }

    private function uniqueNewsSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'berita-bee-bold';
        $slug = $base;
        $counter = 2;

        while (
            News::where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}

