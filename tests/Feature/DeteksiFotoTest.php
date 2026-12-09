<?php

namespace Tests\Feature;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeteksiFotoTest extends TestCase
{
    use DatabaseTransactions;

    private User $akun;

    protected function setUp(): void
    {
        parent::setUp();

        // Kunci asli dipinjam dari database; dihapus sementara supaya config uji yang dipakai.
        SystemSetting::whereIn('key', ['gemini_api_key', 'gemini_model'])->delete();

        config([
            'services.gemini.api_key' => 'kunci-uji-gemini',
            'services.gemini.model' => 'gemini-uji',
            'services.gemini.fallback_models' => ['gemini-uji'],
        ]);

        $this->akun = User::create([
            'name' => 'Penguji Dapur',
            'email' => 'penguji.deteksi@gmail.com',
            'password' => bcrypt('rahasia123'),
            'diet_preferences' => ['Halal'],
            'cooking_skill' => 'Pemula',
        ]);

        $this->actingAs($this->akun);

        // Storage cloud tidak dipakai saat uji supaya URL preview selalu milik server sendiri.
        $supabase = \Mockery::mock(\App\Services\SupabaseService::class);
        $supabase->shouldReceive('isConfigured')->andReturn(false);
        $this->app->instance(\App\Services\SupabaseService::class, $supabase);
    }

    private function jawabanGemini(array $items, string $summary = 'AI mendeteksi 2 bahan.'): void
    {
        $jawaban = json_encode(['summary' => $summary, 'detected_items' => $items]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => $jawaban]]]],
                ],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 20, 'totalTokenCount' => 30],
            ], 200),
        ]);
    }

    /**
     * Isi inlineData yang benar-benar dikirim ke Google untuk permintaan terakhir.
     */
    private function gambarTerkirim(): array
    {
        $pakai = collect(Http::recorded())->last();
        $bagian = $pakai[0]->data()['contents'][0]['parts'];

        $data = collect($bagian)->firstWhere('inlineData') ?? [];

        return [
            'base64' => $data['inlineData']['data'] ?? '',
            'mime' => $data['inlineData']['mimeType'] ?? '',
            'prompt' => $bagian[0]['text'] ?? '',
        ];
    }

    public function test_file_hasil_unggahan_dikirim_ke_ai_dan_previewnya_bisa_dibuka(): void
    {
        $sumber = public_path('images/samples/bumbu-dapur.jpg');
        $this->assertFileExists($sumber, 'Foto contoh bumbu dapur belum terpasang.');

        $this->jawabanGemini([[
            'item_name' => 'Bawang Merah',
            'category' => 'Bumbu Dapur',
            'estimated_quantity' => 8,
            'unit' => 'siung',
            'typical_shelf_life_days' => 20,
        ]]);

        $respons = $this->post(route('vision.analyze'), [
            'image' => new UploadedFile($sumber, 'bumbu.jpg', 'image/jpeg', null, true),
        ]);

        $respons->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_simulated', false)
            ->assertJsonPath('data.detected_items.0.item_name', 'Bawang Merah');

        // Bug lama: path salah dikirim apa adanya sebagai base64 sehingga Google menolak.
        $terkirim = $this->gambarTerkirim();
        $this->assertSame(base64_encode(file_get_contents($sumber)), $terkirim['base64']);
        $this->assertStringStartsWith('image/', $terkirim['mime']);

        // Preview harus menunjuk berkas yang benar-benar ada di folder publik.
        $url = $respons->json('image_url');
        $this->assertNotEmpty($url);

        $relatif = str_replace('storage/', '', ltrim(parse_url($url, PHP_URL_PATH), '/'));
        $this->assertFileExists(public_path('storage/' . $relatif));
        Storage::disk('public')->delete($relatif);
    }

    public function test_hasil_deteksi_dibersihkan_sebelum_dipakai_form_inventaris(): void
    {
        $this->jawabanGemini([
            [
                'item_name' => '  Cabai Rawit Merah  ',
                'category' => '',
                'estimated_quantity' => 0,
                'unit' => '',
                'typical_shelf_life_days' => -5,
            ],
            ['item_name' => ''],
        ]);

        $items = $this->post(route('vision.analyze'), ['sample' => 'pasar'])
            ->assertOk()
            ->json('data.detected_items');

        $this->assertCount(1, $items);
        $this->assertSame('Cabai Rawit Merah', $items[0]['item_name']);
        $this->assertSame('Bahan Pokok', $items[0]['category']);
        $this->assertEquals(1.0, $items[0]['estimated_quantity']);
        $this->assertSame('buah', $items[0]['unit']);
        $this->assertSame(1, $items[0]['typical_shelf_life_days']);
    }

    public function test_sampel_foto_dipakai_langsung_dari_folder_publik(): void
    {
        $this->jawabanGemini([['item_name' => 'Timun', 'category' => 'Sayuran', 'estimated_quantity' => 5, 'unit' => 'buah']]);

        $sumber = public_path('images/samples/belanja-pasar.jpg');

        $this->post(route('vision.analyze'), ['sample' => 'pasar'])
            ->assertOk()
            ->assertJsonPath('is_simulated', false)
            ->assertJsonPath('image_url', asset('images/samples/belanja-pasar.jpg'));

        $this->assertSame(base64_encode(file_get_contents($sumber)), $this->gambarTerkirim()['base64']);
    }

    public function test_sampel_yang_tidak_dikenal_ditolak_dengan_pesan(): void
    {
        $this->post(route('vision.analyze'), ['sample' => 'tidak-ada'])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_kegagalan_api_tidak_lagi_ditutupi_dengan_hasil_palsu(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'error' => ['message' => 'API key not valid. Please pass a valid API key.'],
            ], 400),
        ]);

        $this->post(route('vision.analyze'), ['sample' => 'bumbu'])
            ->assertOk()
            ->assertJsonPath('success', false)
            ->assertJsonPath('is_simulated', false)
            ->assertJsonPath('message', 'Gemini API Key ditolak Google. Perbarui kunci di Pengaturan > Gemini, lalu pindai ulang.');
    }

    public function test_mode_tanpa_kunci_api_diberi_label_contoh(): void
    {
        config(['services.gemini.api_key' => '']);

        $respons = $this->post(route('vision.analyze'), ['sample' => 'kulkas']);

        $respons->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_simulated', true);

        $this->assertStringContainsString('Mode demo', $respons->json('notice'));
    }

    public function test_berkas_foto_hilang_dilaporkan_jelas_ke_pengguna(): void
    {
        $hasil = app(\App\Services\GeminiService::class)
            ->analyzeFridgeVision(storage_path('app/public/vision_uploads/fridge_tidak_ada.jpg'));

        $this->assertFalse($hasil['success']);
        $this->assertStringContainsString('tidak ditemukan', $hasil['message']);
    }

    public function test_foto_dari_kamera_tersimpan_di_folder_public_yang_benar(): void
    {
        $this->jawabanGemini([['item_name' => 'Tomat', 'category' => 'Sayuran', 'estimated_quantity' => 2, 'unit' => 'buah']]);

        $dataUri = 'data:image/jpeg;base64,' . base64_encode(file_get_contents(public_path('images/samples/kulkas-sayur.jpg')));

        $url = $this->post(route('vision.analyze'), ['image_base64' => $dataUri])
            ->assertOk()
            ->json('image_url');

        $relatif = ltrim(parse_url($url, PHP_URL_PATH), '/');
        $relatif = str_replace('storage/', '', $relatif);

        $this->assertFileExists(public_path('storage/' . $relatif));
        Storage::disk('public')->delete($relatif);
    }

    public function test_rekomendasi_resep_memakai_bahan_terdeteksi_dan_foto_wikimedia(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode(['recipes' => [[
                            'title' => 'Tumis Sayur Campur',
                            'description' => 'Tumis praktis dari sayuran yang terdeteksi.',
                            'cooking_time_minutes' => 20,
                            'difficulty' => 'Mudah',
                            'servings' => 2,
                            'used_ingredients' => [['name' => 'Wortel', 'quantity' => '2', 'unit' => 'buah']],
                            'missing_ingredients' => [['name' => 'Garam', 'quantity' => 'secukupnya', 'unit' => '', 'is_staple' => true]],
                            'instructions' => [
                                ['step_number' => 1, 'action' => 'Cuci dan potong sayuran.', 'estimated_minutes' => 5],
                                ['step_number' => 2, 'action' => 'Tumis hingga matang.', 'estimated_minutes' => 15],
                            ],
                            'chef_tips' => 'Jangan memasak sayur terlalu lama.',
                        ]]]),
                    ]]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 20, 'totalTokenCount' => 30],
            ], 200),
            'commons.wikimedia.org/*' => Http::response([
                'query' => ['pages' => [
                    '123' => [
                        'title' => 'File:Tumis Sayur Campur.jpg',
                        'imageinfo' => [[
                            'mime' => 'image/jpeg',
                            'thumburl' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/ae/Tumis_Sayur_Campur.jpg/960px-Tumis_Sayur_Campur.jpg',
                            'url' => 'https://upload.wikimedia.org/wikipedia/commons/a/ae/Tumis_Sayur_Campur.jpg',
                        ]],
                    ],
                ]],
            ], 200),
        ]);

        $response = $this->postJson(route('vision.recommend'), [
            'ingredients' => [
                ['item_name' => 'Wortel'],
                ['item_name' => 'Buncis'],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(3, 'data.recipes')
            ->assertJsonPath('data.recipes.0.title', 'Tumis Sayur Campur')
            ->assertJsonPath('data.recipes.0.image_url', 'https://thumb.wikimedia.org/wikipedia/commons/thumb/a/ae/Tumis_Sayur_Campur.jpg/960px-Tumis_Sayur_Campur.jpg')
            ->assertJsonPath('data.recipes.0.image_credit', 'Foto: Wikimedia Commons')
            ->assertJsonPath('data.recipes.0.image_source_url', 'https://commons.wikimedia.org/wiki/File:Tumis%20Sayur%20Campur.jpg')
            ->assertJsonPath('data.recipes.0.servings', 2)
            ->assertJsonPath('data.recipes.0.used_ingredients.0.name', 'Wortel')
            ->assertJsonPath('data.recipes.0.missing_ingredients.0.name', 'Garam')
            ->assertJsonPath('data.recipes.0.instructions.0.action', 'Cuci dan potong sayuran.')
            ->assertJsonPath('data.recipes.0.chef_tips', 'Jangan memasak sayur terlalu lama.');

        $geminiRequest = collect(Http::recorded())->first(
            fn ($recorded) => str_contains($recorded[0]->url(), 'generativelanguage.googleapis.com')
        );
        $prompt = $geminiRequest[0]->data()['contents'][0]['parts'][0]['text'];

        $this->assertStringContainsString('Wortel, Buncis', $prompt);
        $this->assertSame(1, collect(Http::recorded())->filter(
            fn ($recorded) => str_contains($recorded[0]->url(), 'generativelanguage.googleapis.com')
        )->count());
    }

    public function test_rekomendasi_resep_mewajibkan_bahan_terdeteksi(): void
    {
        $this->postJson(route('vision.recommend'), ['ingredients' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('ingredients');
    }

    public function test_rekomendasi_memakai_foto_bahan_terkait_jika_judul_tidak_cocok(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode(['recipes' => [[
                            'title' => 'Oseng Tempe Cabai Hijau',
                            'description' => 'Oseng tempe pedas.',
                            'cooking_time_minutes' => 20,
                            'difficulty' => 'Mudah',
                            'used_ingredients' => [['name' => 'Tempe', 'quantity' => '1', 'unit' => 'papan']],
                            'instructions' => [['step_number' => 1, 'action' => 'Oseng hingga matang.', 'estimated_minutes' => 15]],
                        ]]]),
                    ]]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 20, 'totalTokenCount' => 30],
            ], 200),
            'commons.wikimedia.org/*' => function ($request) {
                $query = (string) data_get($request->data(), 'gsrsearch', '');
                if ($query !== 'tempe goreng') {
                    return Http::response(['query' => ['pages' => []]], 200);
                }

                return Http::response([
                    'query' => ['pages' => [
                        '456' => [
                            'title' => 'File:Tempe Goreng.jpg',
                            'imageinfo' => [[
                                'mime' => 'image/jpeg',
                                'thumburl' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/3/3f/Tempe_Goreng.jpg/960px-Tempe_Goreng.jpg',
                                'url' => 'https://upload.wikimedia.org/wikipedia/commons/3/3f/Tempe_Goreng.jpg',
                            ]],
                        ],
                    ]],
                ], 200);
            },
        ]);

        $this->postJson(route('vision.recommend'), [
            'ingredients' => [['item_name' => 'Tempe'], ['item_name' => 'Cabai Hijau Besar']],
        ])
            ->assertOk()
            ->assertJsonPath('data.recipes.0.image_url', 'https://thumb.wikimedia.org/wikipedia/commons/thumb/3/3f/Tempe_Goreng.jpg/960px-Tempe_Goreng.jpg')
            ->assertJsonPath('data.recipes.0.image_credit', 'Foto hidangan terkait bahan: Wikimedia Commons')
            ->assertJsonPath('data.recipes.0.image_source_url', 'https://commons.wikimedia.org/wiki/File:Tempe%20Goreng.jpg');
    }

    public function test_foto_rekomendasi_melewati_bumbu_kemasan_dan_memakai_bahan_masakan(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [[
                        'text' => json_encode(['recipes' => [[
                            'title' => 'Tumis Campur Cabai Merah dan Cabai Hijau',
                            'description' => 'Tumis cabai rumahan.',
                            'cooking_time_minutes' => 20,
                            'difficulty' => 'Mudah',
                            'used_ingredients' => [['name' => 'Royco Kaldu Ayam (sachet)', 'quantity' => '1', 'unit' => 'sachet']],
                        ]]]),
                    ]]],
                ]],
                'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 20, 'totalTokenCount' => 30],
            ], 200),
            'commons.wikimedia.org/*' => function ($request) {
                if (data_get($request->data(), 'gsrsearch') !== 'cabe goreng') {
                    return Http::response(['query' => ['pages' => []]], 200);
                }

                return Http::response([
                    'query' => ['pages' => [
                        '789' => [
                            'title' => 'File:Tahu isi goreng plus cabe rawit.jpg',
                            'imageinfo' => [[
                                'mime' => 'image/jpeg',
                                'thumburl' => 'https://thumb.wikimedia.org/wikipedia/commons/thumb/2/28/Tahu_isi_goreng_plus_cabe_rawit.jpg/960px-Tahu_isi_goreng_plus_cabe_rawit.jpg',
                                'url' => 'https://upload.wikimedia.org/wikipedia/commons/2/28/Tahu_isi_goreng_plus_cabe_rawit.jpg',
                            ]],
                        ],
                    ]],
                ], 200);
            },
        ]);

        $this->postJson(route('vision.recommend'), [
            'ingredients' => [
                ['item_name' => 'Royco Kaldu Ayam (sachet)', 'category' => 'Bumbu Instan & Kemasan'],
                ['item_name' => 'Cabe Merah Besar', 'category' => 'Bumbu Dapur'],
                ['item_name' => 'Cabe Hijau Besar', 'category' => 'Bumbu Dapur'],
            ],
        ])
            ->assertOk()
            ->assertJsonCount(3, 'data.recipes')
            ->assertJsonPath('data.recipes.0.image_url', 'https://thumb.wikimedia.org/wikipedia/commons/thumb/2/28/Tahu_isi_goreng_plus_cabe_rawit.jpg/960px-Tahu_isi_goreng_plus_cabe_rawit.jpg')
            ->assertJsonPath('data.recipes.0.image_credit', 'Foto hidangan terkait bahan: Wikimedia Commons');
    }

    public function test_fallback_rekomendasi_menyediakan_detail_resep_tanpa_api_gemini(): void
    {
        config(['services.gemini.api_key' => '']);
        Http::fake();

        $result = app(\App\Services\GeminiService::class)
            ->recommendRecipesFromIngredients(['Wortel', 'Buncis']);

        $this->assertTrue($result['success']);
        $this->assertTrue($result['is_simulated']);
        $this->assertCount(3, $result['data']['recipes']);
        $this->assertCount(3, array_unique(array_column($result['data']['recipes'], 'title')));
        $this->assertNotEmpty($result['data']['recipes'][0]['used_ingredients']);
        $this->assertNotEmpty($result['data']['recipes'][0]['instructions']);
        $this->assertNotEmpty($result['data']['recipes'][0]['chef_tips']);
        Http::assertNothingSent();
    }
}
