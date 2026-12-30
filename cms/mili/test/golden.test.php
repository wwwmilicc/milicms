<?php
// The pages of the test content stay byte for byte what mili/test/fixture/expected.zip holds. The phase-4 generator
// wrote it before the content moved to the generic tables of phase 5, so this is also the test of that move.
// After a deliberate change to the pages: UPDATE_GOLDEN=1 php mili/test/run.php golden, then check the difference.

test('golden: the build of the test content is byte for byte the expected one', function () {
    $root = project_copy('golden');
    $p = site_paths($root);
    $db = open_root($root);
    // The settings of the phase-2 parity fixture: a real address, and every social link (with a & to escape).
    $db->exec("UPDATE settings SET value = 'https://www.maisom-test.com/' WHERE key = 'siteUrl'");
    foreach (['facebook' => 'https://www.facebook.com/maisom?ref=site&lang=en', 'linkedin' => 'https://www.linkedin.com/company/maisom', 'x' => 'https://x.com/maisom',
        'instagram' => 'https://www.instagram.com/maisom', 'youtube' => 'https://www.youtube.com/@maisom', 'tiktok' => 'https://www.tiktok.com/@maisom'] as $k => $v) {
        $db->prepare('UPDATE settings SET value = ? WHERE key = ?')->execute([$v, "social.$k"]);
    }
    // The single pages the migrations make are saved at the time of the test: one day for the lastmod of sitemap.xml.
    $db->exec("UPDATE entries SET updated_at = '2026-11-30T11:27:08Z'");
    same([], build_site($db, $p)['warnings']);

    unlink("{$p['out']}/favicon.ico");
    // The footer shows the year of the build; the expected pages were written in 2026.
    foreach (list_files($p['out']) as $rel) {
        if (str_ends_with($rel, '.html')) write_file("{$p['out']}/$rel", str_replace('© ' . date('Y') . ' ', '© 2026 ', file_get_contents("{$p['out']}/$rel")));
    }
    $zipFile = __DIR__ . '/fixture/expected.zip';
    if (getenv('UPDATE_GOLDEN')) {
        $zip = new ZipArchive();
        $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (list_files($p['out']) as $rel) $zip->addFile("{$p['out']}/$rel", $rel);
        $zip->close();
        return;
    }
    $expected = scratch('golden-expected');
    $zip = new ZipArchive();
    ok($zip->open($zipFile) === true && $zip->extractTo($expected), "cannot read $zipFile");
    $zip->close();
    same_tree($expected, $p['out']);
});
