<?php

namespace App\Http\Controllers;

use App\Services\GeminiService;
use App\Services\HidanganFotoService;
use App\Services\InventoryService;
use App\Services\SupabaseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class VisionController extends Controller
{
    protected GeminiService $geminiService;
    protected HidanganFotoService $fotoService;
    protected InventoryService $inventoryService;
    protected SupabaseService $supabaseService;

    public function __construct(
        GeminiService $geminiService,
        HidanganFotoService $fotoService,
        InventoryService $inventoryService,
        SupabaseService $supabaseService
    ) {
        $this->geminiService = $geminiService;
        $this->fotoService = $fotoService;
        $this->inventoryService = $inventoryService;
        $this->supabaseService = $supabaseService;
    }

    public function index()
    {
        $user = Auth::user();

        return view('vision.index', [
            'user' => $user,
            'sampel' => $this->daftarSampel(),
        ]);
    }

    /**
     * Foto contoh berlisensi bebas yang disimpan lokal (public/images/samples)
     supaya tombol sampel dan foto yang dikirim ke AI selalu gambar yang sama.
     */
    private function daftarSampel(): array
    {
        $daftar = [
            'kulkas' => ['label' => 'Kulkas Sayur', 'file' => 'kulkas-sayur.jpg', 'ket' => 'Sayuran & telur di dalam kulkas'],
            'pasar' => ['label' => 'Belanja Pasar', 'file' => 'belanja-pasar.jpg', 'ket' => 'Belanjaan pasar tradisional'],
            'bumbu' => ['label' => 'Bumbu Dapur', 'file' => 'bumbu-dapur.jpg', 'ket' => 'Bumbu & rempah masakan'],
            'sachet' => ['label' => 'Bumbu Sachet', 'file' => 'bumbu-sachet.jpg', 'ket' => 'Bumbu instan kemasan sachet'],
        ];

        foreach ($daftar as $key => $item) {
            $daftar[$key]['path'] = public_path('images/samples/' . $item['file']);
            $daftar[$key]['url'] = asset('images/samples/' . $item['file']);
            $daftar[$key]['key'] = $key;
        }

        return $daftar;
    }

    public function analyze(Request $request)
    {
        $request->validate([
            'image' => 'nullable|image|max:10240', // max 10MB
            'sample' => 'nullable|string',
            'image_base64' => 'nullable|string',
        ]);

        $imagePath = null;
        $mimeType = 'image/jpeg';
        $imageUrl = null;

        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $ext = strtolower($file->guessExtension() ?: 'jpg');
            $filename = 'fridge_' . bin2hex(random_bytes(6)) . '.' . $ext;

            // Disk public sudah berakar di storage/app/public, jadi folder cukup "vision_uploads"
            $path = $file->storeAs('vision_uploads', $filename, 'public');
            if (!$path) {
                return response()->json([
                    'success' => false,
                    'message' => 'Foto gagal disimpan di server. Periksa izin tulis folder storage lalu ulangi.'
                ], 500);
            }

            $imagePath = Storage::disk('public')->path($path);
            $mimeType = $file->getMimeType() ?: 'image/jpeg';
            $imageUrl = asset('storage/' . $path);

            // Coba upload ke Supabase Storage jika aktif
            if ($this->supabaseService->isConfigured()) {
                $uploadRes = $this->supabaseService->uploadPhotoToStorage($imagePath, $filename, $mimeType);
                if ($uploadRes['success']) {
                    $imageUrl = $uploadRes['url'];
                }
            }
        } elseif ($request->filled('sample')) {
            // Sampel foto demo untuk presentasi: file lokal, tidak perlu unduh saat runtime
            $sampel = $this->daftarSampel()[$request->sample] ?? null;

            if (!$sampel || !is_file($sampel['path'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Foto contoh "' . ($sampel['label'] ?? $request->sample) . '" tidak ditemukan di server.'
                ], 422);
            }

            $imagePath = $sampel['path'];
            $mimeType = mime_content_type($imagePath) ?: 'image/jpeg';
            $imageUrl = $sampel['url'];
        } elseif ($request->filled('image_base64')) {
            $imagePath = $request->image_base64;
            // Jika dikirim berupa base64 data URI dari capture kamera langsung
            if (str_contains($request->image_base64, ';base64,')) {
                try {
                    $parts = explode(';base64,', $request->image_base64);
                    $rawHeader = $parts[0];
                    $mimeType = str_replace('data:', '', $rawHeader) ?: 'image/jpeg';
                    $decoded = base64_decode($parts[1]);
                    $ext = str_contains($mimeType, 'png') ? 'png' : 'jpg';
                    $filename = 'capture_' . bin2hex(random_bytes(6)) . '.' . $ext;
                    Storage::disk('public')->put('vision_uploads/' . $filename, $decoded);
                    $imagePath = Storage::disk('public')->path('vision_uploads/' . $filename);
                    $imageUrl = asset('storage/vision_uploads/' . $filename);
                } catch (\Throwable $e) {
                    // Analisis tetap berjalan memakai data URI aslinya
                }
            }
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Silakan unggah foto kulkas atau pilih salah satu sampel gambar pengujian.'
            ], 422);
        }

        // Panggil Gemini Vision API
        $result = $this->geminiService->analyzeFridgeVision($imagePath, $mimeType);

        return response()->json(array_merge($result, [
            'image_url' => $imageUrl
        ]));
    }

    public function recommendRecipes(Request $request)
    {
        $validated = $request->validate([
            'ingredients' => 'required|array|min:1|max:30',
            'ingredients.*.item_name' => 'required|string|max:120',
            'ingredients.*.category' => 'nullable|string|max:80',
        ]);

        $ingredients = array_values(array_unique(array_filter(array_map(
            fn ($item) => trim($item['item_name']),
            $validated['ingredients']
        ))));

        if ($ingredients === []) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih setidaknya satu bahan untuk mencari rekomendasi resep.',
            ], 422);
        }

        $result = $this->geminiService->recommendRecipesFromIngredients($ingredients);
        $recipes = array_slice(array_values(array_filter(
            (array) data_get($result, 'data.recipes', []),
            fn ($recipe) => is_array($recipe) && !empty($recipe['title'])
        )), 0, 3);

        $ingredientsForPhotos = collect($validated['ingredients'])
            ->reject(function ($item) {
                $name = trim((string) ($item['item_name'] ?? ''));
                $category = strtolower(trim((string) ($item['category'] ?? '')));

                return $category === 'bumbu instan & kemasan'
                    || preg_match('/\b(sachet|bungkus|kemasan|kaldu|bumbu instan|royco|masako|sajiku|racik|kecap|saus|minyak|garam|merica|lada|gula)\b/i', $name);
            })
            ->pluck('item_name')
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->take(2)
            ->values()
            ->all();
        $ingredientsForPhotos = $ingredientsForPhotos ?: $ingredients;

        foreach ($recipes as &$recipe) {
            $photo = null;
            $photoIsIngredientFallback = false;

            try {
                $photo = $this->fotoService->cari(
                    (string) $recipe['title'],
                    null,
                    $ingredients,
                    1,
                    4,
                    0
                );

                if (!$photo) {
                    foreach ($ingredientsForPhotos as $mainIngredient) {
                        $photo = $this->fotoService->cari(
                            $mainIngredient . ' Goreng',
                            null,
                            [$mainIngredient],
                            1,
                            4,
                            0
                        );
                        if ($photo) {
                            $photoIsIngredientFallback = true;
                            break;
                        }
                    }
                }
            } catch (\Throwable) {
                // Rekomendasi tetap berguna meski Wikimedia Commons tidak tersedia.
            }

            $recipe['image_url'] = $photo ?: asset('images/katalog/default-nusantara.svg');
            $recipe['image_credit'] = $photo
                ? ($photoIsIngredientFallback ? 'Foto hidangan terkait bahan: Wikimedia Commons' : 'Foto: Wikimedia Commons')
                : 'Foto belum tersedia';
            $recipe['image_source_url'] = $photo ? $this->commonsFilePageUrl($photo) : null;
            $recipe['servings'] = max(1, (int) ($recipe['servings'] ?? 2));
            $recipe['used_ingredients'] = is_array($recipe['used_ingredients'] ?? null) ? $recipe['used_ingredients'] : $ingredients;
            $recipe['missing_ingredients'] = is_array($recipe['missing_ingredients'] ?? null) ? $recipe['missing_ingredients'] : [];
            $recipe['instructions'] = is_array($recipe['instructions'] ?? null) ? $recipe['instructions'] : [];
            $recipe['chef_tips'] = trim((string) ($recipe['chef_tips'] ?? ''));
        }
        unset($recipe);

        $result['data']['recipes'] = $recipes;

        return response()->json($result);
    }

    private function commonsFilePageUrl(string $imageUrl): ?string
    {
        $path = parse_url($imageUrl, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }

        $segments = array_values(array_filter(explode('/', trim($path, '/'))));
        $thumbIndex = array_search('thumb', $segments, true);
        $filename = $thumbIndex !== false
            ? ($segments[$thumbIndex + 3] ?? '')
            : basename($path);

        if ($filename === '') {
            return null;
        }

        return 'https://commons.wikimedia.org/wiki/File:' . rawurlencode(str_replace('_', ' ', rawurldecode($filename)));
    }

    public function saveBatch(Request $request)
    {
        $user = Auth::user();
        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.item_name' => 'required|string',
            'items.*.category' => 'required|string',
            'items.*.estimated_quantity' => 'required|numeric',
            'items.*.unit' => 'required|string',
            'items.*.typical_shelf_life_days' => 'nullable|integer',
            'items.*.storage_location' => 'nullable|string',
            'items.*.freshness_notes' => 'nullable|string',
        ]);

        $importedCount = $this->inventoryService->importVisionBatch($user->id, $validated['items']);

        return redirect()->route('inventory.index')
            ->with('success', "Hebat! Sebanyak {$importedCount} bahan makanan dari foto berhasil diidentifikasi dan ditambahkan ke inventaris dapur Anda.");
    }
}

