<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

class SeoController extends Controller
{
    /**
     * robots.txt dinamis agar URL sitemap mengikuti domain aplikasi.
     *
     * Content-Signal menyatakan izin penggunaan konten untuk agen AI.
     * Area setelah login selalu privat, sehingga hanya halaman publik
     * (beranda, login, tentang, kontak, syarat) yang diindeks.
     */
    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Content-Signal: search=yes, ai-train=no, ai-input=no',
            'Allow: /$',
            'Allow: /login',
            'Allow: /tentang',
            'Allow: /kontak',
            'Allow: /syarat',
            'Disallow: /',
            '',
            'Sitemap: '.url('/sitemap.xml'),
        ];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * Sitemap berisi halaman publik saja; area setelah login bersifat privat.
     * lastmod diambil dari tanggal ubah nyata berkas view halaman (fallback ke
     * SITEMAP_LASTMOD) agar agen tahu kapan konten benar-benar berubah.
     */
    public function sitemap(): Response
    {
        $fallback = (string) config('seo.lastmod');

        $urls = [
            ['loc' => url('/login'), 'view' => 'auth/login.blade.php', 'changefreq' => 'monthly', 'priority' => '1.0'],
            ['loc' => url('/tentang'), 'view' => 'public/tentang.blade.php', 'changefreq' => 'monthly', 'priority' => '0.8'],
            ['loc' => url('/kontak'), 'view' => 'public/kontak.blade.php', 'changefreq' => 'yearly', 'priority' => '0.6'],
            ['loc' => url('/syarat'), 'view' => 'public/syarat.blade.php', 'changefreq' => 'yearly', 'priority' => '0.4'],
        ];

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $url) {
            $lastmod = $this->viewLastmod($url['view'], $fallback);

            $xml .= '  <url>'."\n";
            $xml .= '    <loc>'.e($url['loc']).'</loc>'."\n";
            if ($lastmod !== '') {
                $xml .= '    <lastmod>'.e($lastmod).'</lastmod>'."\n";
            }
            $xml .= '    <changefreq>'.$url['changefreq'].'</changefreq>'."\n";
            $xml .= '    <priority>'.$url['priority'].'</priority>'."\n";
            $xml .= '  </url>'."\n";
        }

        $xml .= '</urlset>'."\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /**
     * Tanggal ubah berkas view sebagai lastmod (W3C date, YYYY-MM-DD).
     */
    private function viewLastmod(string $relativeView, string $fallback): string
    {
        $path = resource_path('views/'.$relativeView);

        if (is_file($path)) {
            return date('Y-m-d', (int) filemtime($path));
        }

        return $fallback;
    }

    /**
     * llms.txt — ringkasan situs untuk agen LLM (lihat llmstxt.org).
     * Hanya menjelaskan produk publik; tidak membocorkan data internal.
     */
    public function llms(): Response
    {
        return $this->text($this->llmsBody());
    }

    /**
     * llms-full.txt — versi lengkap: daftar modul + FAQ.
     */
    public function llmsFull(): Response
    {
        return $this->text($this->llmsBody()."\n".$this->llmsDetail());
    }

    /**
     * Representasi Markdown beranda untuk agen yang meminta
     * Accept: text/markdown. Jauh lebih hemat token daripada HTML.
     */
    public function homeMarkdown(): Response
    {
        $md = "# ALIM — Academic Learning & Information Management\n\n";
        $md .= "ALIM adalah sistem informasi manajemen pendidikan untuk sekolah dan pesantren,\n";
        $md .= "dikembangkan untuk Ponpes Abu Hurairah Mataram. Platform ini menyatukan data GTK\n";
        $md .= "(guru dan tenaga kependidikan), data santri, akademik, keasramaan, dan administrasi\n";
        $md .= "dalam satu sistem berbasis web. Akses utama menggunakan akun pegawai sehingga\n";
        $md .= "sebagian besar area bersifat privat.\n\n";
        $md .= $this->llmsBody(withTitle: false);
        $md .= "\n".$this->contactMarkdown();
        $md .= "\n## Catatan untuk agen\n\n";
        $md .= "- Halaman ini adalah representasi Markdown dari ".url('/login')."\n";
        $md .= "- Versi HTML: ".url('/login')."\n";
        $md .= "- llms.txt: ".url('/llms.txt')."\n";
        $md .= "- Sitemap: ".url('/sitemap.xml')."\n";

        return $this->text($md, 'text/markdown; charset=UTF-8');
    }

    /**
     * MCP Server Card (SEP-1649). Server MCP ALIM bersifat privat;
     * kartu ini mendeklarasikan identitas dan kapabilitas tanpa
     * membuka endpoint yang butuh autentikasi.
     */
    public function mcpServerCard(): Response
    {
        $card = [
            'name' => 'alim',
            'title' => 'ALIM — Academic Learning & Information Management',
            'description' => 'Kartu server MCP untuk ALIM. Server MCP utamanya bersifat privat dan memerlukan autentikasi pegawai.',
            'version' => (string) config('seo.version', '1.0.0'),
            'protocolVersion' => '2025-06-18',
            // Endpoint server MCP yang butuh autentikasi. Kartu ini sendiri
            // adalah metadata publik, bukan endpoint transport.
            'endpoint' => url('/mcp'),
            'transport' => ['type' => 'http', 'url' => url('/mcp')],
            'capabilities' => [
                'tools' => ['listChanged' => false],
                'resources' => false,
                'prompts' => false,
            ],
            'authentication' => [
                'required' => true,
                'scheme' => 'session',
                'loginUrl' => url('/login'),
            ],
            'documentation' => url('/llms.txt'),
            'homepage' => url('/login'),
            'contact' => array_filter([
                'email' => config('seo.organization.email') ?: null,
                'url' => url('/kontak'),
            ]),
            'sameAs' => config('seo.organization.same_as') ?: [],
        ];

        return response(
            json_encode($card, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            200,
            ['Content-Type' => 'application/json; charset=UTF-8']
        );
    }

    private function text(string $body, string $contentType = 'text/plain; charset=UTF-8'): Response
    {
        return response(rtrim($body)."\n", 200, ['Content-Type' => $contentType]);
    }

    private function llmsBody(bool $withTitle = true): string
    {
        $lines = $withTitle ? [
            '# ALIM — Academic Learning & Information Management',
            '',
        ] : [];

        array_push($lines,
            '> Sistem informasi manajemen pendidikan (SIMP) untuk sekolah dan pesantren. ALIM',
            '> mengelola data GTK, data santri, akademik, keasramaan, dan administrasi dalam',
            '> satu platform web. Akses memerlukan akun pegawai; area setelah login bersifat',
            '> privat.',
            '',
            'ALIM dikembangkan dan digunakan oleh Ponpes Abu Hurairah Mataram, Nusa Tenggara Barat.',
            'Halaman publik berikut boleh diindeks; area aplikasi di balik login tidak terbuka',
            'untuk agen.',
            '',
            '## Halaman publik',
            '',
            '- [Masuk ke ALIM]('.url('/login').'): halaman masuk serta ringkasan produk dan kontak.',
            '- [Tentang ALIM]('.url('/tentang').'): profil organisasi, tujuan, dan cakupan platform.',
            '- [Kontak]('.url('/kontak').'): alamat, e-mail, dan telepon resmi.',
            '- [Ketentuan layanan]('.url('/syarat').'): syarat penggunaan dan kebijakan data.',
            '',
            '## Format mesin',
            '',
            '- [llms.txt]('.url('/llms.txt').'): ringkasan situs untuk model bahasa.',
            '- [llms-full.txt]('.url('/llms-full.txt').'): ringkasan lengkap plus FAQ.',
            '- [Beranda versi Markdown]('.url('/index.md').'): versi Markdown dari halaman masuk.',
            '- [Sitemap]('.url('/sitemap.xml').'): daftar URL publik dengan tanggal lastmod.',
            '- [MCP Server Card]('.url('/.well-known/mcp/server-card.json').'): kartu server MCP (SEP-1649).',
            '',
            '## Kontak',
            '',
            '- Organisasi: '.(config('seo.organization.legal_name') ?: 'ALIM'),
            '- Alamat: '.(config('seo.organization.address') ?: '-'),
            '- E-mail: '.(config('seo.organization.email') ?: '-'),
            '- Telepon: '.(config('seo.organization.phone') ?: '-'),
            '- Halaman kontak: '.url('/kontak'),
            '',
        );

        return implode("\n", $lines);
    }

    /**
     * Blok kontak mesin-baca untuk representasi Markdown.
     */
    private function contactMarkdown(): string
    {
        $org = config('seo.organization');
        $lines = ['## Kontak', ''];

        if (! empty($org['legal_name'])) {
            $lines[] = '- Organisasi: '.$org['legal_name'];
        }
        if (! empty($org['address'])) {
            $lines[] = '- Alamat: '.$org['address'];
        }
        if (! empty($org['email'])) {
            $lines[] = '- E-mail: ['.$org['email'].'](mailto:'.$org['email'].')';
        }
        if (! empty($org['phone'])) {
            $lines[] = '- Telepon: ['.$org['phone'].'](tel:'.preg_replace('/[^0-9+]/', '', $org['phone']).')';
        }
        $lines[] = '- Halaman kontak: '.url('/kontak');

        if (! empty($org['same_as'])) {
            $lines[] = '';
            $lines[] = '## Profil resmi';
            $lines[] = '';
            foreach ($org['same_as'] as $profile) {
                $lines[] = '- '.$profile;
            }
        }

        return implode("\n", $lines)."\n";
    }

    private function llmsDetail(): string
    {
        $lines = [
            '## Modul',
            '',
            '- **Data GTK**: profil guru dan tenaga kependidikan, jabatan, dan beban kerja.',
            '- **Akademik**: tahun ajaran, kelas, jadwal KBM, nilai, dan rapor.',
            '- **Keasramaan**: santri mukim, kamar, izin, dan kegiatan asrama.',
            '- **Administrasi**: surat, SK, arsip, dan verifikasi dokumen.',
            '- **Keuangan dan sarpras**: tagihan, inventaris, dan pemeliharaan.',
            '',
            '## FAQ',
            '',
            '### Apa itu ALIM?',
            'ALIM adalah sistem informasi manajemen pendidikan berbasis web untuk sekolah dan',
            'pesantren yang menyatukan data akademik, kepegawaian, keasramaan, dan administrasi.',
            '',
            '### Siapa yang dapat membuat akun?',
            'Akun hanya diberikan kepada pegawai yang ditunjuk. Pendaftaran terbuka maupun',
            'massal tidak tersedia; hubungi admin sekolah untuk penugasan akun.',
            '',
            '### Bagaimana memverifikasi dokumen atau surat?',
            'Gunakan tautan verifikasi ber-token yang tercetak pada dokumen, dengan pola',
            url('/verifikasi-surat/{token}').', tanpa memerlukan login.',
            '',
        ];

        return implode("\n", $lines);
    }
}
