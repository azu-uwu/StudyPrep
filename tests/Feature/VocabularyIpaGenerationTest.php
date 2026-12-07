<?php

namespace Tests\Feature;

use App\Models\Topic;
use App\Models\User;
use App\Services\IpaPronunciationService;
use Illuminate\Cache\ArrayStore;
use Illuminate\Contracts\Cache\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesStudyPrepSchema;
use Tests\TestCase;

class VocabularyIpaGenerationTest extends TestCase
{
    use CreatesStudyPrepSchema;
    use RefreshDatabase;

    private User $student;

    private Topic $personalTopic;

    /**
     * @var list<string>
     */
    private array $tempDirs = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:') {
            $this->markTestSkipped('Bảo vệ an toàn: Test chỉ được phép chạy trên SQLite :memory: độc lập.');
        }

        $this->createStudyPrepSchema();
        config(['cache.limiter' => 'array']);
        Cache::flush();

        $this->student = User::create([
            'user_name' => 'ipa_student_'.uniqid(),
            'full_name' => 'Học viên Test IPA',
            'email' => 'ipa_'.uniqid().'@studyprep.test',
            'password_hash' => bcrypt('Password123!'),
            'role' => 'student',
            'status' => 'ACTIVE',
            'energy' => 5,
        ]);

        $this->personalTopic = Topic::create([
            'name' => 'Từ vựng cá nhân Test IPA',
            'description' => 'Chủ đề kiểm thử IPA',
            'user_id' => $this->student->user_id,
            'parent_topic_id' => null,
        ]);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            if (is_dir($dir)) {
                File::deleteDirectory($dir);
            }
        }

        parent::tearDown();
    }

    public function test_guest_cannot_access_ipa_generation_endpoint(): void
    {
        $response = $this->postJson(route('tu-vung.pronunciation.generate'), [
            'word' => 'beautiful',
        ]);

        $response->assertStatus(401);
    }

    public function test_common_words_return_standard_ipa_from_dictionary_api(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.dictionaryapi.dev/api/v2/entries/en/beautiful' => Http::response([
                ['phonetic' => '/ˈbjuːtɪfəl/', 'meanings' => [['partOfSpeech' => 'adjective']]],
            ], 200),
            'https://api.dictionaryapi.dev/api/v2/entries/en/important' => Http::response([
                ['phonetic' => '/ɪmˈpɔːtənt/', 'meanings' => [['partOfSpeech' => 'adjective']]],
            ], 200),
            'https://api.dictionaryapi.dev/api/v2/entries/en/schedule' => Http::response([
                ['phonetic' => '/ˈskɛdʒuːl/', 'meanings' => [['partOfSpeech' => 'noun']]],
            ], 200),
            'https://api.dictionaryapi.dev/api/v2/entries/en/enough' => Http::response([
                ['phonetic' => '/ɪˈnʌf/', 'meanings' => [['partOfSpeech' => 'adverb']]],
            ], 200),
            'https://api.dictionaryapi.dev/api/v2/entries/en/through' => Http::response([
                ['phonetic' => '/θɹuː/', 'meanings' => [['partOfSpeech' => 'preposition']]],
            ], 200),
        ]);

        $expected = [
            'beautiful' => '/ˈbjuːtɪfəl/',
            'important' => '/ɪmˈpɔːtənt/',
            'schedule' => '/ˈskɛdʒuːl/',
            'enough' => '/ɪˈnʌf/',
            'through' => '/θɹuː/',
        ];

        foreach ($expected as $word => $ipa) {
            $response = $this->actingAs($this->student)
                ->postJson(route('tu-vung.pronunciation.generate'), [
                    'word' => $word,
                ]);

            $response->assertStatus(200)
                ->assertJson([
                    'success' => true,
                    'status' => 'found',
                    'found' => true,
                    'word' => $word,
                    'ipa' => $ipa,
                    'source' => 'dictionary_api',
                    'fallback_used' => false,
                ]);
        }
    }

    public function test_homographs_return_multiple_variants_and_respect_part_of_speech_preference(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://api.dictionaryapi.dev/api/v2/entries/en/record' => Http::response([
                ['phonetic' => '/ˈɹɛkɚd/', 'meanings' => [['partOfSpeech' => 'noun']]],
                ['phonetic' => '/ɹiˈkɔɹd/', 'meanings' => [['partOfSpeech' => 'verb']]],
            ], 200),
            'https://api.dictionaryapi.dev/api/v2/entries/en/present' => Http::response([
                ['phonetic' => '/ˈpɹɛzənt/', 'meanings' => [['partOfSpeech' => 'noun']]],
                ['phonetic' => '/pɹɪˈzɛnt/', 'meanings' => [['partOfSpeech' => 'verb']]],
            ], 200),
            'https://api.dictionaryapi.dev/api/v2/entries/en/read' => Http::response([
                ['phonetic' => '/ɹiːd/', 'meanings' => [['partOfSpeech' => 'verb']]],
                ['phonetic' => '/ɹɛd/', 'meanings' => [['partOfSpeech' => 'adjective']]],
            ], 200),
            'https://api.dictionaryapi.dev/api/v2/entries/en/lead' => Http::response([
                ['phonetic' => '/liːd/', 'meanings' => [['partOfSpeech' => 'verb']]],
                ['phonetic' => '/lɛd/', 'meanings' => [['partOfSpeech' => 'noun']]],
            ], 200),
        ]);

        // Khi chọn Noun cho "record" -> ưu tiên /ˈɹɛkɚd/, vẫn trả đủ 2 biến thể
        $nounResponse = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), [
                'word' => 'record',
                'part_of_speech' => 'Noun',
            ]);

        $nounResponse->assertStatus(200)
            ->assertJson([
                'found' => true,
                'ipa' => '/ˈɹɛkɚd/',
            ])
            ->assertJsonCount(2, 'variants');

        // Khi chọn Verb cho "record" -> dùng lại Cache (không gọi lại API) và ưu tiên /ɹiˈkɔɹd/
        $verbResponse = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), [
                'word' => 'record',
                'part_of_speech' => 'Verb',
            ]);

        $verbResponse->assertStatus(200)
            ->assertJson([
                'found' => true,
                'ipa' => '/ɹiˈkɔɹd/',
                'cached' => true,
            ])
            ->assertJsonCount(2, 'variants');

        Http::assertSentCount(1);

        // Kiểm tra thêm present, read, lead đều trả nhiều biến thể
        foreach (['present', 'read', 'lead'] as $multiWord) {
            $res = $this->actingAs($this->student)
                ->postJson(route('tu-vung.pronunciation.generate'), [
                    'word' => $multiWord,
                ]);
            $res->assertStatus(200)->assertJson(['found' => true]);
            $this->assertGreaterThanOrEqual(2, count($res->json('variants')));
        }
    }

    public function test_api_failures_fallback_to_offline_ipa_dict_and_parse_multiple_variants(): void
    {
        $tempDir = $this->makeTempDictDir([
            'en_US.txt' => "record\t/ˈɹɛkɝd/, /ɹəˈkɔɹd/, /ɹɪˈkɔɹd/\nschedule\t/ˈskɛdʒuɫ/, /ˈskɛdʒʊɫ/\n",
            'en_UK.txt' => "catalogue\t/kˈætəlɒɡ/\n",
        ]);

        $this->app->instance(
            IpaPronunciationService::class,
            new IpaPronunciationService($tempDir, 'https://api.dictionaryapi.dev/api/v2/entries/en', false)
        );

        Http::preventStrayRequests();
        Http::fake([
            'https://api.dictionaryapi.dev/api/v2/entries/en/record' => Http::response(['message' => 'Rate limited'], 429),
            'https://api.dictionaryapi.dev/api/v2/entries/en/catalogue' => fn () => throw new ConnectionException('Connection timed out'),
        ]);

        // HTTP 429 -> fallback sang ipa-dict và tách đúng nhiều biến thể trên 1 dòng
        $res429 = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), [
                'word' => 'record',
            ]);

        $res429->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'fallback_success',
                'found' => true,
                'ipa' => '/ˈɹɛkɝd/',
                'source' => 'ipa_dict',
                'fallback_used' => true,
            ])
            ->assertJsonCount(3, 'variants');

        // Timeout / mất kết nối -> fallback sang ipa-dict (kể cả en_UK.txt nếu en_US.txt không có)
        $resTimeout = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), [
                'word' => 'catalogue',
            ]);

        $resTimeout->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'fallback_success',
                'found' => true,
                'ipa' => '/kˈætəlɒɡ/',
                'source' => 'ipa_dict',
                'fallback_used' => true,
            ]);
    }

    public function test_phrase_lookup_preserves_order_and_rejects_partial_composite_when_any_token_missing(): void
    {
        $tempDir = $this->makeTempDictDir([
            'en_US.txt' => "look\t/ˈlʊk/\nafter\t/ˈæftɚ/\n",
        ]);

        $this->app->instance(
            IpaPronunciationService::class,
            new IpaPronunciationService($tempDir, 'https://api.dictionaryapi.dev/api/v2/entries/en', false)
        );

        Http::preventStrayRequests();
        Http::fake([
            'https://api.dictionaryapi.dev/api/v2/entries/en/look%20after' => Http::response([], 404),
            'https://api.dictionaryapi.dev/api/v2/entries/en/look' => Http::response([
                ['phonetic' => '/lʊk/'],
            ], 200),
            'https://api.dictionaryapi.dev/api/v2/entries/en/after' => Http::response([], 404),
            'https://api.dictionaryapi.dev/api/v2/entries/en/look%20zzmissingword999' => Http::response([], 404),
            'https://api.dictionaryapi.dev/api/v2/entries/en/zzmissingword999' => Http::response([], 404),
        ]);

        // Cụm từ đủ 2 thành phần (look từ API + after từ ipa-dict) -> giữ đúng thứ tự và trả parts
        $okPhrase = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), [
                'word' => '  look   after  ',
            ]);

        $okPhrase->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'fallback_success',
                'found' => true,
                'word' => 'look after',
                'is_phrase' => true,
                'ipa' => '/lʊk ˈæftɚ/',
                'source' => 'phrase_composite',
                'fallback_used' => true,
            ])
            ->assertJsonCount(2, 'parts');

        // Cụm từ thiếu 1 thành phần -> KHÔNG được trả về phiên âm ghép thiếu
        $incompletePhrase = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), [
                'word' => 'look zzmissingword999',
            ]);

        $incompletePhrase->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'not_found',
                'found' => false,
                'is_phrase' => true,
                'ipa' => null,
                'source' => null,
            ])
            ->assertJsonCount(2, 'parts');

        $parts = $incompletePhrase->json('parts');
        $this->assertTrue($parts[0]['found']);
        $this->assertFalse($parts[1]['found']);
    }

    public function test_missing_dictionary_files_and_unavailable_espeak_do_not_break_lookup_or_saving(): void
    {
        $missingDir = storage_path('app/dictionaries_missing_'.uniqid());

        $this->app->instance(
            IpaPronunciationService::class,
            new IpaPronunciationService(
                $missingDir,
                'https://api.dictionaryapi.dev/api/v2/entries/en',
                true,
                'nonexistent-espeak-ng-binary-xyz'
            )
        );

        Http::preventStrayRequests();
        Http::fake([
            'https://api.dictionaryapi.dev/api/v2/entries/en/xyznonexistentword999' => Http::response([], 404),
        ]);

        $lookupRes = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), [
                'word' => 'xyznonexistentword999',
            ]);

        $lookupRes->assertStatus(200)
            ->assertJson([
                'success' => true,
                'status' => 'not_found',
                'found' => false,
                'ipa' => null,
                'source' => null,
            ]);

        // Không chặn lưu từ vựng khi không có phiên âm
        $storeRes = $this->actingAs($this->student)
            ->postJson(route('tu-vung.topics.vocabularies.store', $this->personalTopic->topic_id), [
                'word' => 'xyznonexistentword999',
                'meaning_vi' => 'từ kiểm thử không có IPA',
                'pronunciation' => null,
            ]);

        $storeRes->assertStatus(201);
        $this->assertDatabaseHas('vocabularies', [
            'topic_id' => $this->personalTopic->topic_id,
            'word' => 'xyznonexistentword999',
            'pronunciation' => null,
        ]);
    }

    public function test_espeak_output_validation_rejects_invalid_strings_and_accepts_valid_ipa(): void
    {
        $service = new IpaPronunciationService;

        $this->assertTrue($service->isValidIpa('/ˈbjuːtɪfəl/'));
        $this->assertTrue($service->isValidIpa('/lʊk ˈæftɚ/'));
        $this->assertFalse($service->isValidIpa(''));
        $this->assertFalse($service->isValidIpa('Error: failed to initialize voice'));
        $this->assertFalse($service->isValidIpa('sh: 1: espeak-ng: not found'));
        $this->assertFalse($service->isValidIpa('/12345/'));
        $this->assertFalse($service->isValidIpa('/<script>alert(1)</script>/'));
    }

    public function test_cache_stores_valid_results_only_and_handles_force_refresh_cooldown(): void
    {
        $emptyDir = $this->makeTempDictDir([]);
        $this->app->instance(
            IpaPronunciationService::class,
            new IpaPronunciationService($emptyDir, 'https://api.dictionaryapi.dev/api/v2/entries/en', false)
        );

        Http::preventStrayRequests();
        Http::fakeSequence('https://api.dictionaryapi.dev/api/v2/entries/en/resilient')
            ->push(['message' => 'Upstream error'], 500)
            ->push([['phonetic' => '/ɹɪˈzɪljənt/']], 200)
            ->push([['phonetic' => '/ɹɪˈzɪl.i.ənt/']], 200);

        // Lần 1: API lỗi + không có fallback -> KHÔNG lưu lỗi vào cache
        $first = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), ['word' => 'resilient']);
        $first->assertStatus(200)->assertJson(['found' => false, 'status' => 'not_found']);

        // Lần 2: API hồi phục -> vẫn gọi API và lần này mới lưu cache
        $second = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), ['word' => '  RESILIENT  ']);
        $second->assertStatus(200)->assertJson([
            'found' => true,
            'ipa' => '/ɹɪˈzɪljənt/',
            'cached' => false,
        ]);

        // Lần 3: tra lại bình thường -> lấy từ Cache, không gọi thêm HTTP
        $third = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), ['word' => 'resilient']);
        $third->assertStatus(200)->assertJson([
            'found' => true,
            'ipa' => '/ɹɪˈzɪljənt/',
            'cached' => true,
        ]);
        Http::assertSentCount(2);

        // Lần 4: force_refresh=true lần đầu -> cập nhật kết quả mới và bật cooldown
        $fourth = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), [
                'word' => 'resilient',
                'force_refresh' => true,
            ]);
        $fourth->assertStatus(200)->assertJson([
            'found' => true,
            'ipa' => '/ɹɪˈzɪl.i.ənt/',
            'cached' => false,
        ]);
        Http::assertSentCount(3);

        // Lần 5: force_refresh=true ngay lập tức trong thời gian cooldown -> dùng lại cache mới, không spam API
        $fifth = $this->actingAs($this->student)
            ->postJson(route('tu-vung.pronunciation.generate'), [
                'word' => 'resilient',
                'force_refresh' => true,
            ]);
        $fifth->assertStatus(200)->assertJson([
            'found' => true,
            'ipa' => '/ɹɪˈzɪl.i.ənt/',
            'cached' => true,
        ]);
        Http::assertSentCount(3);
    }

    public function test_cache_lock_fallback_works_when_store_does_not_implement_lock_provider(): void
    {
        $innerStore = new ArrayStore;
        $wrapperStore = new class($innerStore) implements Store
        {
            public function __construct(private ArrayStore $inner) {}

            public function get($key)
            {
                return $this->inner->get($key);
            }

            public function many(array $keys)
            {
                return $this->inner->many($keys);
            }

            public function put($key, $value, $seconds)
            {
                return $this->inner->put($key, $value, $seconds);
            }

            public function putMany(array $values, $seconds)
            {
                return $this->inner->putMany($values, $seconds);
            }

            public function increment($key, $value = 1)
            {
                return $this->inner->increment($key, $value);
            }

            public function decrement($key, $value = 1)
            {
                return $this->inner->decrement($key, $value);
            }

            public function forever($key, $value)
            {
                return $this->inner->forever($key, $value);
            }

            public function touch($key, $seconds)
            {
                return $this->inner->touch($key, $seconds);
            }

            public function forget($key)
            {
                return $this->inner->forget($key);
            }

            public function flush()
            {
                return $this->inner->flush();
            }

            public function getPrefix()
            {
                return $this->inner->getPrefix();
            }
        };

        $previousDriver = Cache::getDefaultDriver();
        config(['cache.stores.nolock' => ['driver' => 'nolock']]);
        Cache::extend('nolock', fn () => Cache::repository($wrapperStore));
        Cache::setDefaultDriver('nolock');

        try {
            $emptyDir = $this->makeTempDictDir([]);
            $service = new IpaPronunciationService($emptyDir, 'https://api.dictionaryapi.dev/api/v2/entries/en', false);

            Http::preventStrayRequests();
            Http::fake([
                'https://api.dictionaryapi.dev/api/v2/entries/en/steady' => Http::response([
                    ['phonetic' => '/ˈstɛdi/'],
                ], 200),
            ]);

            $res = $service->lookup('steady');

            $this->assertTrue($res['found']);
            $this->assertSame('/ˈstɛdi/', $res['ipa']);
        } finally {
            Cache::setDefaultDriver($previousDriver);
        }
    }

    public function test_backend_never_auto_generates_or_overwrites_existing_pronunciation_on_store_and_update(): void
    {
        Http::preventStrayRequests(); // Nếu store/update tự gọi API sẽ bị chặn ngay

        // 1. Tạo từ mới với IPA thủ công -> giữ nguyên đúng giá trị gửi lên
        $storeRes = $this->actingAs($this->student)
            ->postJson(route('tu-vung.topics.vocabularies.store', $this->personalTopic->topic_id), [
                'word' => 'schedule',
                'meaning_vi' => 'lịch trình',
                'pronunciation' => '/ˈmæn.ju.əl/',
            ]);

        $storeRes->assertStatus(201);
        $vocabId = (int) $storeRes->json('vocabulary.vocabulary_id');

        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $vocabId,
            'pronunciation' => '/ˈmæn.ju.əl/',
        ]);

        // 2. Cập nhật các trường khác mà KHÔNG gửi field pronunciation -> phải giữ nguyên IPA hiện tại
        $updateWithoutPron = $this->actingAs($this->student)
            ->patchJson(route('tu-vung.topics.vocabularies.update', [
                'topic' => $this->personalTopic->topic_id,
                'vocabulary' => $vocabId,
            ]), [
                'word' => 'schedule',
                'meaning_vi' => 'lịch làm việc mới',
            ]);

        $updateWithoutPron->assertStatus(200);
        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $vocabId,
            'meaning_vi' => 'lịch làm việc mới',
            'pronunciation' => '/ˈmæn.ju.əl/',
        ]);

        // 3. Request có gắn cờ is_auto_pronunciation=true nhưng chưa confirm -> Backend bảo vệ không cho ghi đè
        $autoOverwriteBlocked = $this->actingAs($this->student)
            ->patchJson(route('tu-vung.topics.vocabularies.update', [
                'topic' => $this->personalTopic->topic_id,
                'vocabulary' => $vocabId,
            ]), [
                'word' => 'schedule',
                'meaning_vi' => 'lịch làm việc mới',
                'pronunciation' => '/ˈskɛdʒuːl/',
                'is_auto_pronunciation' => true,
            ]);

        $autoOverwriteBlocked->assertStatus(200);
        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $vocabId,
            'pronunciation' => '/ˈmæn.ju.əl/',
        ]);

        // 4. Người dùng chủ động chỉnh sửa IPA thủ công -> cập nhật đúng giá trị mới
        $manualUpdate = $this->actingAs($this->student)
            ->patchJson(route('tu-vung.topics.vocabularies.update', [
                'topic' => $this->personalTopic->topic_id,
                'vocabulary' => $vocabId,
            ]), [
                'word' => 'schedule',
                'meaning_vi' => 'lịch làm việc mới',
                'pronunciation' => '/ˈʃedʒ.uːl/',
            ]);

        $manualUpdate->assertStatus(200);
        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => $vocabId,
            'pronunciation' => '/ˈʃedʒ.uːl/',
        ]);

        // 5. Tạo từ mới không nhập pronunciation -> lưu null, không tự sinh ở backend
        $storeEmptyPron = $this->actingAs($this->student)
            ->postJson(route('tu-vung.topics.vocabularies.store', $this->personalTopic->topic_id), [
                'word' => 'important',
                'meaning_vi' => 'quan trọng',
            ]);

        $storeEmptyPron->assertStatus(201);
        $this->assertDatabaseHas('vocabularies', [
            'vocabulary_id' => (int) $storeEmptyPron->json('vocabulary.vocabulary_id'),
            'word' => 'important',
            'pronunciation' => null,
        ]);
    }

    public function test_real_bundled_ipa_dict_resolves_all_sample_words_offline(): void
    {
        $realDictDir = storage_path('app/dictionaries');
        if (! is_file($realDictDir.DIRECTORY_SEPARATOR.'en_US.txt')) {
            $this->markTestSkipped('Thiếu file en_US.txt trong storage/app/dictionaries.');
        }

        $service = new IpaPronunciationService($realDictDir, 'https://api.dictionaryapi.dev/api/v2/entries/en', false);

        Http::preventStrayRequests();
        Http::fake([
            'https://api.dictionaryapi.dev/api/v2/entries/en/*' => Http::response([], 503),
        ]);

        $sampleWords = ['beautiful', 'important', 'schedule', 'record', 'present', 'read', 'lead', 'enough', 'through'];

        foreach ($sampleWords as $word) {
            $result = $service->lookup($word);
            $this->assertTrue($result['found'], "Từ '{$word}' phải tra được từ ipa-dict offline.");
            $this->assertSame('ipa_dict', $result['source']);
            $this->assertNotEmpty($result['ipa']);
            $this->assertTrue($service->isValidIpa((string) $result['ipa']));
        }
    }

    public function test_personal_topic_page_renders_ipa_lookup_controls_without_accent_selector(): void
    {
        $response = $this->actingAs($this->student)
            ->get(route('tu-vung.show', $this->personalTopic->topic_id));

        $response->assertStatus(200)
            ->assertSee('id="modalCreateVocabulary"', false)
            ->assertSee('id="vocabPronunciationInput"', false)
            ->assertSee('id="btnRegenerateIpa"', false)
            ->assertSee('Tạo lại phiên âm')
            ->assertSee('id="ipaLookupStatus"', false)
            ->assertSee('id="ipaVariantsWrap"', false)
            ->assertSee('id="ipaConfirmOverwriteBox"', false)
            ->assertSee(route('tu-vung.pronunciation.generate'), false);
    }

    /**
     * @param  array<string, string>  $files
     */
    private function makeTempDictDir(array $files): string
    {
        $dir = storage_path('app/test_ipa_dict_'.uniqid());
        File::makeDirectory($dir, 0755, true);

        foreach ($files as $filename => $content) {
            file_put_contents($dir.DIRECTORY_SEPARATOR.$filename, $content);
        }

        $this->tempDirs[] = $dir;

        return $dir;
    }
}
