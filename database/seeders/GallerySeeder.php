<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\Gallery;
use App\Models\User;
use Illuminate\Database\Seeder;

class GallerySeeder extends Seeder
{
    public function run(): void
    {
        $uploaderId = User::where('role', UserRole::Admin)->orderBy('id')->value('id');

        $photos = [
            ['images/demo/team-huddle.jpg', 'landscape', 'Kebersamaan Tim Sebelum Latihan', 'Momen kekompakan para pemain Bee Bold Soccer School sebelum sesi latihan dimulai.'],
            ['images/demo/goalkeeper-training.jpg', 'portrait', 'Sesi Latihan Kiper Akademi', 'Penjaga gawang muda berlatih refleks dan penyelamatan bola di bawah mistar.'],
            ['images/demo/tournament-trophy.jpg', 'landscape', 'Perayaan Juara Turnamen U-14', 'Skuad Bee Bold mengangkat piala usai tampil konsisten sepanjang turnamen.'],
            ['images/demo/match-kickoff.jpg', 'portrait', 'Pemanasan Pra-Pertandingan', 'Persiapan fisik dan umpan pendek para siswa menjelang laga persahabatan.'],
            ['images/demo/training-drills.jpg', 'landscape', 'Latihan Agility & Dribbling', 'Program pengembangan kelincahan dan kontrol bola menggunakan cone di lapangan.'],
            ['images/demo/tactics-workshop.jpg', 'landscape', 'Sesi Arahan Taktik Pelatih', 'Penjelasan skema permainan dan posisi tim melalui papan taktik di pinggir lapangan.'],
            ['images/lapangan.jpg', 'landscape', 'Home Ground Lapangan UIN 2', 'Suasana lapangan latihan utama Bee Bold Soccer School di Kota Bandung.'],
            ['images/demo/youth-action.jpg', 'landscape', 'Aksi Pertandingan Kelompok Youth', 'Pemain kategori Youth menampilkan teknik tendangan dalam laga uji coba.'],
            ['images/demo/community-clinic.jpg', 'landscape', 'Coaching Clinic Komunitas', 'Kegiatan sosial dan pengenalan sepak bola ceria bersama anak-anak Bandung.'],
            ['images/demo/goalkeeper-training.jpg', 'portrait', 'Evaluasi Teknik Penjaga Gawang', 'Pendampingan intensif pelatih kiper untuk meningkatkan ketenangan di area penalti.'],
            ['images/demo/training-drills.jpg', 'landscape', 'Pembinaan Teknik Dasar Grassroot', 'Latihan rutin kelompok usia Grassroot untuk membangun fondasi bermain yang kuat.'],
            ['images/demo/match-kickoff.jpg', 'portrait', 'Fokus & Sportivitas di Lapangan', 'Menanamkan sikap disiplin dan kerja sama tim sejak sesi pemanasan.'],
        ];

        foreach ($photos as $index => [$imagePath, $ratio, $title, $caption]) {
            $gallery = Gallery::firstOrNew(['title' => $title]);
            $gallery->fill([
                'image_path' => $imagePath,
                'media_type' => Gallery::MEDIA_IMAGE,
                'caption' => $caption,
                'grid_ratio' => $ratio,
                'is_highlighted_on_home' => $index < 6,
            ]);
            $gallery->uploaded_by = $uploaderId;
            $gallery->save();
        }
    }
}
