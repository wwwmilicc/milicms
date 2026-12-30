<?php
// Writes template/mili/assets/js/millie.js, Mili of the page heads of the theme mili (partials/millie.twig), from the
// rig in dev/doc/millie: the drawing (millie-data.js) and the motion (millie-rig.js) as they are, with less motion respected
// (no blinking, no eyes after the pointer, no change of face), and the start for the site. Run it after changing
// dev/doc/millie; theme.test.php fails until both match. Usage: php mili/tools/millie.php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);

/** millie.js as built from dev/doc/millie beside the site folder $root. */
function millie_js(string $root): string
{
    $data = trim(file_get_contents("$root/../dev/doc/millie/millie-data.js"));
    $rig = trim(str_replace("\r\n", "\n", file_get_contents("$root/../dev/doc/millie/millie-rig.js")));
    foreach ([
        "    let alive = true;\n" => "    let alive = true;\n    const still = matchMedia('(prefers-reduced-motion: reduce)').matches; // the site: no blinking, no eyes after the pointer\n",
        "      if (!alive) return;\n      setTimeout(() => {" => "      if (!alive || still) return;\n      setTimeout(() => {",
        'if (opt.follow !== false) addEventListener' => 'if (opt.follow !== false && !still) addEventListener',
        "if (svg.dataset.s === 'idle' && !document.hidden && Math.random() < .5)" => "if (!still && svg.dataset.s === 'idle' && !document.hidden && Math.random() < .5)",
    ] as $a => $b) {
        if (substr_count($rig, $a) !== 1) throw new RuntimeException("millie-rig.js has changed where the site edits it: $a");
        $rig = str_replace($a, $b, $rig);
    }
    $head = <<<'JS'
        /* Mili of the page heads of theme mili (partials/millie.twig): <div data-millie="pose"> gets Mili in that pose, one of
           idle listen think talk work wait happy wave celebrate surprise sorry sleep angry. Made from source/doc/millie: the
           drawing (millie-data.js, traced from the reference pictures) and the rig (millie-rig.js), with less motion respected:
           no blinking and no eyes after the pointer then (site.css stops the CSS motion). mili/tools/millie.php writes this
           file again after they change. */
        JS;
    $start = <<<'JS'
        // The site: Mili in each <div data-millie> of the page.
        document.querySelectorAll('[data-millie]').forEach((el) => Millie.create(el, { state: el.dataset.millie }));
        JS;
    return "$head\n$data\n$rig\n\n$start\n";
}

if (get_included_files()[0] === __FILE__) {
    $file = dirname(__DIR__, 2) . '/template/mili/assets/js/millie.js';
    file_put_contents($file, millie_js(dirname(__DIR__, 2)));
    echo 'Written: ', $file, ' (', filesize($file), " bytes)\n";
}
