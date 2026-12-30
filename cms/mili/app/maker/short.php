<?php
// The short forms of the cms tags (tags.php): short_tags() writes the long ones of a template anew, for the themes the
// maker makes (output.php) and for one written before there were short forms (tools/short-tags.php).
declare(strict_types=1);

/**
 * $src with its tags in their short forms: {list scode=news page=1} as {list news page}, [list:title] as [title] where
 * the innermost list is that one, {if([list:i]==1)} as {if [i]=1}, and as= left out where nothing needs it. The Twig it
 * becomes is the same (checked here: a tag that would become another stays long). $fields as for cms_tags(). A template
 * with a wrong tag throws its SyntaxError.
 */
function short_tags(string $src, array $fields = []): string
{
    $src = short_order(short_as($src, $fields), $fields); // still long forms, and in the same meaning
    $want = cms_tags($src, $fields);
    $edits = [];
    foreach (TagCompiler::tokens($src, $fields) as [$from, $to, $list]) {
        $old = substr($src, $from, $to - $from);
        $new = short_tag($old, $list);
        if ($new !== $old) $edits[] = [$from, $to, $new];
    }
    $apply = function (array $edits) use ($src): string {
        foreach (array_reverse($edits) as [$from, $to, $new]) $src = substr_replace($src, $new, $from, $to - $from);
        return $src;
    };
    $same = function (array $edits) use ($apply, $want, $fields): bool {
        try {
            return cms_tags($apply($edits), $fields) === $want;
        } catch (Twig\Error\SyntaxError) {
            return false;
        }
    };
    if ($same($edits)) return $apply($edits);
    $good = [];
    foreach ($edits as $e) if ($same([...$good, $e])) $good[] = $e; // all but those that would change something
    return $apply($good);
}

/** One tag in its short form; $list: the list [title] in it would be of (TagCompiler::tokens()). */
function short_tag(string $tag, ?array $list): string
{
    if (preg_match('/^\{[{%#]/', $tag)) return $tag; // Twig
    if ($list !== null) $tag = preg_replace('/(?<![\w\])])\[' . $list[1] . ':([a-z][a-z0-9_]*)(?=\s*[\]|]|\s+(?:[a-z][a-z0-9_]*=|drophtml\b))/', '[$1', $tag);
    $tag = preg_replace('/(?<=\s)(' . implode('|', CMS_SWITCHES) . ')=(["\']?)1\2(?=[\s\]}|])/', '$1', $tag);
    $tag = preg_replace('/(\{sort:[a-z]+\s+)scode=(?=[\w{\[])/', '$1', $tag);
    if (preg_match('/^\{([a-z]+)\s/', $tag, $m) && isset(CMS_NAMED[$m[1]])) return preg_replace('/^(\{[a-z]+\s+)' . CMS_NAMED[$m[1]] . '=/', '$1', $tag);
    if (!preg_match('/^\{(if|elseif)\s*\((.*)\)\s*\}$/s', $tag, $m)) return $tag;
    // == outside quotes is =
    $cond = preg_replace_callback('/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'|(?<![=!<>])==(?!=)/s', fn ($x) => $x[0] === '==' ? '=' : $x[0], trim($m[2]));
    return "{{$m[1]} $cond}";
}

/** $src with the parameter a name stands for (CMS_NAMED) first in its tag: {list num=5 scode=news} as {list scode=news num=5}. */
function short_order(string $src, array $fields): string
{
    foreach (array_reverse(TagCompiler::tokens($src, $fields)) as [$from, $to]) {
        $tag = substr($src, $from, $to - $from);
        if (!preg_match('/^\{([a-z]+)\s/', $tag, $m) || !isset(CMS_NAMED[$m[1]]) || str_contains($tag, "\n")) continue;
        // a value: in quotes, or without spaces, a tag in it counting as one piece
        if (!preg_match('/^(\{[a-z]+)((?:\s+[a-z_]+=(?:"[^"]*"|\'[^\']*\'|(?:\{[^{}]*\}|\[[^\[\]]*\]|[^\s{}\[\]])+))+?)\s+(' . CMS_NAMED[$m[1]] . '=(?:"[^"]*"|\'[^\']*\'|(?:\{[^{}]*\}|\[[^\[\]]*\]|[^\s{}\[\]])+))(?=[\s}])/', $tag, $p)) continue;
        $src = substr_replace($src, "$p[1] $p[3]$p[2]" . substr($tag, strlen($p[0])), $from, $to - $from);
    }
    return $src;
}

/** $src without the as= of a list whose items can go by the name of its kind: none of that kind around it is used in it. */
function short_as(string $src, array $fields): string
{
    for ($skip = 0;; ) {
        $tokens = TagCompiler::tokens($src, $fields);
        $found = null;
        foreach ($tokens as $k => [$from, $to]) {
            $tag = substr($src, $from, $to - $from);
            if ($from < $skip || !preg_match('/^\{([a-z]+)\s(?:.*\s)?as=(["\']?)([a-z][a-z0-9_]*)\2(?=[\s}])/s', $tag, $m) || !isset(CMS_LISTS[$m[1]])) continue;
            $found = [$k, $m[1], $m[3]];
            break;
        }
        if ($found === null) return $src;
        [$k, $kind, $as] = $found;
        $skip = $tokens[$k][1];
        $bare = false; // whether a list of that kind in it has items of the same name
        for ($end = $k + 1, $depth = 1; $end < count($tokens); $end++) { // its end tag
            $tag = substr($src, $tokens[$end][0], $tokens[$end][1] - $tokens[$end][0]);
            if (preg_match('/^\{' . $kind . '[\s}]/', $tag)) {
                $depth++;
                $bare = $bare || !preg_match('/\sas=/', $tag);
            } elseif ($tag === "{/$kind}" && --$depth === 0) break;
        }
        $body = substr($src, $skip, $tokens[$end][0] - $skip);
        // [nav:…] in it is of the list around it, or of one inside it that shows no more after this
        if ($as !== $kind && ($bare || str_contains($body, "[$kind:") || str_contains($body, "as=$as"))) continue;
        $open = preg_replace('/\sas=(["\']?)' . $as . '\1(?=[\s}])/', '', substr($src, $tokens[$k][0], $skip - $tokens[$k][0]));
        if ($as !== $kind) $body = str_replace("[$as:", "[$kind:", $body);
        $src = substr($src, 0, $tokens[$k][0]) . $open . $body . substr($src, $tokens[$end][0]);
        $skip = $tokens[$k][0] + strlen($open);
    }
}
