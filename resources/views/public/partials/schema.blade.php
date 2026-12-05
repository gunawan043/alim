@php
    $org = config('seo.organization');
    $orgUrl = url('/');

    $organization = array_filter([
        '@type' => 'EducationalOrganization',
        '@id' => $orgUrl.'#organization',
        'name' => $org['name'],
        'legalName' => $org['legal_name'],
        'description' => $org['description'] ?? null,
        'url' => $orgUrl,
        'logo' => $org['logo'] ? url($org['logo']) : null,
        'email' => $org['email'] ?: null,
        'telephone' => $org['phone'] ?: null,
        'address' => [
            '@type' => 'PostalAddress',
            'addressLocality' => $org['locality'] ?? $org['address'],
            'addressRegion' => $org['region'] ?? null,
            'addressCountry' => $org['country'] ?? 'ID',
        ],
        'sameAs' => $org['same_as'] ?: null,
    ], fn ($v) => $v !== null && $v !== '' && $v !== []);

    // Alamat terstruktur (addressLocality) di atas memakai teks bebas;
    // bila kosong kita tetap menampilkan negara.
    if (empty($org['address'])) {
        $organization['address'] = ['@type' => 'PostalAddress', 'addressCountry' => 'ID'];
    }

    // ContactPoint agar telepon/e-mail tetap terbaca mesin walau kosong.
    if (! empty($org['email']) || ! empty($org['phone'])) {
        $organization['contactPoint'] = array_filter([
            '@type' => 'ContactPoint',
            'contactType' => 'customer support',
            'email' => $org['email'] ?: null,
            'telephone' => $org['phone'] ?: null,
            'areaServed' => 'ID',
            'availableLanguage' => ['id'],
        ]);
    }

    $website = [
        '@type' => 'WebSite',
        '@id' => $orgUrl.'#website',
        'url' => $orgUrl,
        'name' => 'ALIM',
        'description' => 'Sistem informasi manajemen pendidikan untuk sekolah dan pesantren.',
        'inLanguage' => 'id-ID',
        'publisher' => ['@id' => $orgUrl.'#organization'],
    ];

    $graph = [
        $organization,
        $website,
        [
            '@type' => 'WebPage',
            '@id' => url()->current().'#webpage',
            'url' => url()->current(),
            'name' => $__env->yieldContent('title') ?: 'ALIM',
            'isPartOf' => ['@id' => $orgUrl.'#website'],
            'about' => ['@id' => $orgUrl.'#organization'],
            'inLanguage' => 'id-ID',
        ],
    ];

    // Halaman boleh menyisipkan node tambahan lewat @section('schema_extra');
    // isinya JSON array node schema.org yang digabung ke @graph.
    $schemaExtra = trim($__env->yieldContent('schema_extra'));
    if ($schemaExtra !== '') {
        $extraNodes = json_decode($schemaExtra, true);
        if (is_array($extraNodes)) {
            $graph = array_merge($graph, array_values($extraNodes));
        }
    }
@endphp
<script type="application/ld+json">
{!! json_encode(['@'.'context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) !!}
</script>
