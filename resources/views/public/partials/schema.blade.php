@php
    $org = config('seo.organization');
    $orgUrl = url('/');

    $organization = array_filter([
        '@type' => 'EducationalOrganization',
        '@id' => $orgUrl.'#organization',
        'name' => $org['name'],
        'legalName' => $org['legal_name'],
        'url' => $orgUrl,
        'logo' => $org['logo'] ? url($org['logo']) : null,
        'email' => $org['email'] ?: null,
        'telephone' => $org['phone'] ?: null,
        'address' => [
            '@type' => 'PostalAddress',
            'addressLocality' => $org['address'],
            'addressCountry' => 'ID',
        ],
        'sameAs' => $org['same_as'] ?: null,
    ], fn ($v) => $v !== null && $v !== '' && $v !== []);

    // Alamat terstruktur (addressLocality) di atas memakai teks bebas;
    // bila kosong kita tetap menampilkan negara.
    if (empty($org['address'])) {
        $organization['address'] = ['@type' => 'PostalAddress', 'addressCountry' => 'ID'];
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
@endphp
<script type="application/ld+json">
{!! json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) !!}
</script>
