<?php

namespace Tests\Feature;

use App\Services\Chatbot\IntentMatcher;
use Tests\TestCase;

/** Pertanyaan tentang ujian tidak boleh dijawab dengan penolakan nilai (temuan uji emulator 10-12-2026). */
class ChatbotIntentUjianTest extends TestCase
{
    public function test_pertanyaan_jadwal_ujian_masuk_intent_ujian(): void
    {
        $m = new IntentMatcher();
        $this->assertSame('cek_ujian', $m->match('Halo, jadwal ujian kapan?'));
        $this->assertSame('cek_ujian', $m->match('kapan ulangan matematika'));
    }

    public function test_nilai_dan_hasil_ujian_tetap_diblok_sebagai_nilai(): void
    {
        $m = new IntentMatcher();
        $this->assertSame('cek_nilai', $m->match('saya mau lihat nilai ujian dong'));
        $this->assertSame('cek_nilai', $m->match('hasil ujian saya berapa'));
    }

    public function test_jadwal_pelajaran_tetap_intent_jadwal(): void
    {
        $this->assertSame('cek_jadwal', (new IntentMatcher())->match('jadwal pelajaran hari ini'));
    }
}
