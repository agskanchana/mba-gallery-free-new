<?php
/**
 * The gallery screen: a small drawing for every choice that is easier to see than to read
 * (admin/gallery-screen.php). Drawings only: nothing here does anything.
 *
 * @package MEDBEAFGALLERY
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * One rectangle.
 *
 * @param float  $x      Left edge; the drawings are 120 wide and 74 high.
 * @param float  $y      Top edge.
 * @param float  $w      Width.
 * @param float  $h      Height.
 * @param string $colour b before photo, a after photo, d dark text, l light area, w white, p the chosen one, m quiet text.
 * @param float  $round  Corner radius.
 * @return string
 */
function medbeafgallery_gs_box($x, $y, $w, $h, $colour, $round = 3) {
    $colours = array('b' => '#c4d0dc', 'a' => '#7f9fc0', 'd' => '#22364f', 'l' => '#dde5ed', 'w' => '#fff', 'p' => '#1c7c84', 'm' => '#9fb0c2');

    return '<rect x="' . round($x, 2) . '" y="' . round($y, 2) . '" width="' . round($w, 2) . '" height="' . round($h, 2) . '" rx="' . $round . '" fill="' . $colours[$colour] . '"/>';
}

/** Before and after next to each other. */
function medbeafgallery_gs_pair($x, $y, $w, $h) {
    return medbeafgallery_gs_box($x, $y, ($w - 1) / 2, $h, 'b', 2) . medbeafgallery_gs_box($x + ($w + 1) / 2, $y, ($w - 1) / 2, $h, 'a', 2);
}

/** The same drawing in columns and rows; $draw gets x, y, width, height and the number. */
function medbeafgallery_gs_grid($draw, $columns, $rows, $x, $y, $w, $h, $gap) {
    $cw  = ($w - ($columns - 1) * $gap) / $columns;
    $ch  = ($h - ($rows - 1) * $gap) / $rows;
    $out = '';
    for ($i = 0; $i < $columns * $rows; $i++) {
        $out .= call_user_func($draw, $x + ($i % $columns) * ($cw + $gap), $y + floor($i / $columns) * ($ch + $gap), $cw, $ch, $i);
    }

    return $out;
}

/** The same drawing several times; $draw gets the number. */
function medbeafgallery_gs_times($n, $draw) {
    $out = '';
    for ($i = 0; $i < $n; $i++) {
        $out .= call_user_func($draw, $i);
    }

    return $out;
}

/** One circle. */
function medbeafgallery_gs_circle($x, $y, $r, $colour) {
    return medbeafgallery_gs_box($x - $r, $y - $r, 2 * $r, 2 * $r, $colour, $r);
}

/** Head and shoulders. */
function medbeafgallery_gs_face($x) {
    return '<g transform="translate(' . $x . ' 6)"><ellipse cx="0" cy="21" rx="12" ry="16" fill="#fff"/><path d="M-19 62c2-14 9-19 19-19s17 5 19 19z" fill="#fff"/><path d="M-12 16c2-14 22-14 24 0-7-5-17-5-24 0z" fill="#1c7c84" opacity=".55"/></g>';
}

/** A photo under a hand that wipes it to the other one. */
function medbeafgallery_gs_wipe($first, $second, $hex) {
    return medbeafgallery_gs_box(30, 6, 60, 62, $first, 5) . '<path d="M66 6h19a5 5 0 0 1 5 5v52a5 5 0 0 1-5 5H54z" fill="' . $hex . '"/><path d="M70 36l12 11-6 .6 3 6-3 1.4-3-6-4 4z" fill="#22364f"/>';
}

/** A page with a card on it, in the colours of a style. */
function medbeafgallery_gs_colours($page, $card, $line, $accent, $round) {
    return '<rect x="1" y="1" width="118" height="72" rx="6" fill="' . $page . '" stroke="' . $line . '"/><rect x="28" y="12" width="64" height="50" rx="' . $round . '" fill="' . $card . '" stroke="' . $line . '" stroke-width="1.5"/><rect x="42" y="30" width="36" height="14" rx="' . min(7, $round) . '" fill="' . $accent . '"/>';
}

/**
 * The drawing of one choice.
 *
 * @param string $name Which one; unknown names have none.
 * @return string An <svg>, or ''.
 */
function medbeafgallery_gs_drawing($name) {
    $box    = 'medbeafgallery_gs_box';
    $pair   = 'medbeafgallery_gs_pair';
    $circle = 'medbeafgallery_gs_circle';
    $in     = '';

    switch ($name) {
        // What visitors start with.
        case 'start-cases':
            $in = medbeafgallery_gs_times(4, function ($n) use ($box) {
                return $box(6 + $n * 22, 7, 19, 8, $n ? 'l' : 'p', 4);
            }) . medbeafgallery_gs_grid($pair, 3, 2, 6, 20, 108, 46, 4);
            break;
        case 'start-map-large':
            $in = $box(6, 6, 76, 62, 'l', 5) . medbeafgallery_gs_face(44) . $box(10, 16, 16, 6, 'w') . $box(62, 26, 16, 6, 'w') . $box(62, 40, 13, 6, 'w') . $box(26, 18.6, 10, 0.9, 'm', 0) . $box(52, 28.6, 10, 0.9, 'm', 0)
                . $pair(86, 8, 28, 18) . $pair(86, 30, 28, 18) . $box(86, 56, 28, 10, 'p');
            break;
        case 'start-map':
            $in = $box(6, 6, 42, 62, 'l', 5) . medbeafgallery_gs_face(27) . medbeafgallery_gs_grid($pair, 2, 2, 53, 6, 61, 62, 4);
            break;
        case 'start-match':
            $in = $box(6, 6, 38, 62, 'l', 5) . $box(11, 12, 26, 4, 'd', 2) . $box(11, 22, 14, 8, 'p', 4) . $box(27, 22, 12, 8, 'w', 4) . $box(11, 38, 12, 7, 'w', 3.5) . $box(25, 38, 14, 7, 'w', 3.5) . $box(11, 50, 16, 7, 'w', 3.5)
                . $box(49, 6, 38, 62, 'a', 5) . $box(91, 6, 23, 29, 'b', 4) . $box(91, 39, 23, 29, 'b', 4);
            break;
        case 'start-hub':
            $in = medbeafgallery_gs_times(3, function ($n) use ($box, $pair) {
                return $pair(6 + $n * 37, 8, 34, 34) . $box(8 + $n * 37, 48, 22, 4, 'd', 2) . $box(8 + $n * 37, 56, 13, 3, 'l', 1.5);
            });
            break;
        case 'start-index':
            $in = medbeafgallery_gs_times(4, function ($n) use ($box) {
                $wide = array(46, 62, 38, 54);
                return $box(6, 8 + $n * 16, $wide[$n], 8, 1 === $n ? 'd' : 'b', 2);
            }) . $pair(72, 14, 40, 28);
            break;
        case 'start-doctors':
            $in = medbeafgallery_gs_times(3, function ($n) use ($circle) {
                return $circle(16 + $n * 24, 16, 9, $n ? 'b' : 'p');
            }) . medbeafgallery_gs_grid($pair, 3, 1, 6, 34, 108, 32, 4);
            break;

        // The category bar.
        case 'bar-carousel':
            $in = medbeafgallery_gs_times(5, function ($n) use ($box, $circle) {
                return $circle(16 + $n * 22, 26, 9, $n ? 'b' : 'p') . $box(8 + $n * 22, 40, 16, 3.4, 'm', 1.7);
            });
            break;
        case 'bar-grid':
            $in = medbeafgallery_gs_times(4, function ($n) use ($box, $circle) {
                return $box(6 + $n * 27.5, 14, 25.5, 40, $n ? 'l' : 'p', 4) . $circle(18.7 + $n * 27.5, 28, 6.5, $n ? 'a' : 'w') . $box(11 + $n * 27.5, 41, 15.5, 4, $n ? 'm' : 'w', 2);
            });
            break;
        case 'bar-buttons':
            $in = medbeafgallery_gs_times(4, function ($n) use ($box) {
                return $box(6 + $n * 28, 28, 24, 14, $n ? 'l' : 'p', 4);
            });
            break;
        case 'bar-dropdown':
            $in = $box(24, 26, 72, 17, 'l', 4) . $box(31, 32.5, 34, 4, 'd', 2) . '<path d="M82 32l4 4.5 4-4.5" fill="none" stroke="#22364f" stroke-width="1.8"/>';
            break;
        case 'bar-photos':
            $in = medbeafgallery_gs_times(3, function ($n) use ($box, $circle) {
                return $box(6 + $n * 37, 26, 34, 17, $n ? 'l' : 'p', 8.5) . $circle(15 + $n * 37, 34.5, 6, $n ? 'a' : 'w') . $box(24 + $n * 37, 32.5, 12, 4, $n ? 'm' : 'w', 2);
            });
            break;
        case 'bar-icons':
            $in = medbeafgallery_gs_times(3, function ($n) use ($box) {
                return $box(6 + $n * 37, 26, 34, 17, $n ? 'l' : 'p', 8.5) . '<path d="M' . (15 + $n * 37) . ' 30l1.4 3 3.3.3-2.5 2.2.8 3.2-3-1.7-3 1.7.8-3.2-2.5-2.2 3.3-.3z" fill="' . ($n ? '#22364f' : '#fff') . '"/>' . $box(24 + $n * 37, 32.5, 12, 4, $n ? 'm' : 'w', 2);
            });
            break;
        case 'bar-tabs':
            $in = medbeafgallery_gs_times(4, function ($n) use ($box) {
                return $box(8 + $n * 28, 28, 18, 4.5, $n ? 'm' : 'p', 2);
            }) . $box(6, 42, 108, 1.2, 'b', 0) . $box(6, 40.5, 24, 3, 'p', 1.5);
            break;
        case 'bar-search':
            $in = $box(16, 18, 88, 17, 'l', 8) . '<circle cx="27" cy="26" r="3.6" fill="none" stroke="#22364f" stroke-width="1.6"/>' . $box(36, 24.5, 36, 4, 'm', 2) . medbeafgallery_gs_times(3, function ($n) use ($box) {
                return $box(24 + $n * 26, 44, 21, 9, 'b', 4.5);
            });
            break;
        case 'bar-menu':
            $in = medbeafgallery_gs_times(5, function ($n) use ($box) {
                return $box(6, 8 + $n * 12, 28, 8, $n ? 'l' : 'p', 3);
            }) . medbeafgallery_gs_grid($pair, 2, 2, 42, 8, 72, 58, 4);
            break;

        // Filters, search and sort.
        case 'filter-side':
            $in = $box(6, 6, 32, 62, 'l', 5) . medbeafgallery_gs_times(5, function ($n) use ($box) {
                return $box(11, 13 + $n * 11, 5, 5, 1 === $n ? 'p' : 'w', 1.5) . $box(19, 14 + $n * 11, 13, 3, 'm', 1.5);
            }) . medbeafgallery_gs_grid($pair, 2, 2, 43, 6, 71, 62, 4);
            break;
        case 'filter-button':
            $in = $box(6, 6, 34, 13, 'p', 6.5) . $box(12, 10.5, 10, 1.8, 'w', 0.9) . $box(14, 13.5, 6, 1.8, 'w', 0.9) . $box(25, 11, 10, 3.4, 'w', 1.7) . medbeafgallery_gs_grid($pair, 3, 2, 6, 24, 108, 44, 4);
            break;
        case 'filter-search':
            $in = $box(10, 10, 100, 17, 'l', 8) . '<circle cx="22" cy="18" r="3.6" fill="none" stroke="#22364f" stroke-width="1.6"/>' . $box(32, 16.5, 30, 4, 'd', 2) . medbeafgallery_gs_grid($pair, 3, 1, 10, 34, 100, 30, 4);
            break;
        case 'filter-sort':
            $in = $box(62, 6, 52, 13, 'l', 4) . $box(68, 10.5, 24, 4, 'd', 2) . '<path d="M102 10.5l3.5 4 3.5-4" fill="none" stroke="#22364f" stroke-width="1.8"/>' . $box(62, 22, 52, 34, 'w', 4) . $box(62, 22, 52, 34, 'l', 4) . $box(68, 28, 30, 3.6, 'p', 1.8) . $box(68, 37, 34, 3.6, 'm', 1.8) . $box(68, 46, 22, 3.6, 'm', 1.8) . $pair(6, 24, 50, 32);
            break;

        // How cases are arranged.
        case 'layout-cards':
            $in = medbeafgallery_gs_grid(function ($x, $y, $w, $h) use ($box, $pair) {
                return $pair($x, $y, $w, $h - 7) . $box($x, $y + $h - 5, $w * 0.6, 3, 'm', 1.5);
            }, 3, 2, 6, 8, 108, 58, 5);
            break;
        case 'layout-masonry':
            $in = $pair(6, 8, 34, 34) . $pair(6, 46, 34, 20) . $pair(43, 8, 34, 20) . $pair(43, 32, 34, 34) . $pair(80, 8, 34, 28) . $pair(80, 40, 34, 26);
            break;
        case 'layout-rows':
            $in = medbeafgallery_gs_times(2, function ($r) use ($box, $pair) {
                return $box(6, 6 + $r * 33, 26, 4, 'd', 2) . medbeafgallery_gs_times(4, function ($n) use ($pair, $r) {
                    return $pair(6 + $n * 30, 14 + $r * 33, 27, 19);
                });
            });
            break;
        case 'layout-story':
            $in = $pair(6, 8, 56, 26) . $box(70, 12, 36, 4, 'd', 2) . $box(70, 20, 42, 3, 'l', 1.5) . $pair(58, 38, 56, 26) . $box(8, 42, 36, 4, 'd', 2) . $box(8, 50, 42, 3, 'l', 1.5);
            break;
        case 'layout-wall':
            $in = $box(42, 4, 36, 9, 'l', 4.5) . $box(60, 4, 18, 9, 'p', 4.5) . medbeafgallery_gs_grid(function ($x, $y, $w, $h, $n) use ($box) {
                return $box($x, $y, $w, $h, $n % 6 < 4 ? 'a' : 'b');
            }, 6, 2, 6, 18, 108, 48, 3);
            break;
        case 'layout-open':
            $in = medbeafgallery_gs_times(6, function ($n) use ($box) {
                return $box(6 + $n * 18.6, 6, 15.5, 15, 1 === $n ? 'a' : 'b') . $box(6 + $n * 18.6, 60, 15.5, 12, 'b');
            }) . $box(6, 24, 108.5, 33, 'd', 4) . $box(6, 24, 58, 33, 'a', 4) . $box(72, 33, 28, 4, 'w', 2) . $box(72, 41, 18, 3, 'm', 1.5);
            break;

        // How the two photos are compared.
        case 'photo-split':
            $in = $pair(22, 6, 76, 62);
            break;
        case 'photo-reveal':
            $in = medbeafgallery_gs_wipe('b', 'a', '#7f9fc0');
            break;
        case 'photo-refined':
            $in = medbeafgallery_gs_times(3, function ($n) use ($box) {
                return $box(12 + $n * 33, 6, 30, 44, 1 === $n ? 'a' : 'b', 5) . $box(12 + $n * 33, 55, 21, 3.6, 'd', 1.8) . $box(12 + $n * 33, 62, 14, 3, 'm', 1.5);
            });
            break;
        case 'photo-after-first':
            $in = medbeafgallery_gs_wipe('a', 'b', '#c4d0dc');
            break;
        case 'photo-slider':
            $in = $box(30, 6, 60, 62, 'a', 5) . $box(30, 6, 32, 62, 'b', 5) . $box(61, 6, 2, 62, 'w', 0) . $circle(62, 37, 8, 'w');
            break;
        case 'photo-switch':
            $in = $box(30, 6, 60, 62, 'a', 5) . $box(41, 52, 38, 11, 'w', 5.5) . $box(60, 53.5, 17.5, 8, 'p', 4);
            break;
        case 'photo-stacked':
            $in = $box(28, 6, 64, 30, 'b', 4) . $box(28, 38, 64, 30, 'a', 4);
            break;

        // The window of a case.
        case 'window-standard':
            $in = $box(14, 8, 92, 58, 'l', 5) . $box(18, 18, 84, 44, 'b') . '<path d="M60 18h39a3 3 0 0 1 3 3v38a3 3 0 0 1-3 3H60z" fill="#7f9fc0"/>' . $box(59, 18, 2, 44, 'w', 0) . $circle(60, 40, 6, 'w') . $box(18, 11, 26, 3.6, 'd', 1.8);
            break;
        case 'window-cinema':
            $in = $box(6, 6, 108, 62, 'd', 5) . $box(40, 12, 40, 42, 'a') . medbeafgallery_gs_times(5, function ($n) use ($box) {
                return $box(38 + $n * 9, 58, 7, 6, 'm', 1);
            });
            break;
        case 'window-desk':
            $in = $box(10, 8, 100, 58, 'l', 5) . $box(15, 15, 43, 32, 'b') . $box(61, 15, 43, 32, 'a') . $box(15, 53, 36, 4, 'd', 2) . $box(61, 53, 26, 4, 'm', 2);
            break;
        case 'window-story':
            $in = $box(36, 4, 48, 66, 'l', 4) . $pair(41, 9, 38, 20) . $box(41, 33, 32, 3.4, 'd', 1.7) . medbeafgallery_gs_times(4, function ($n) use ($box) {
                return $box(41 + $n * 9.8, 41, 8.4, 11, 'a', 1.5);
            }) . $box(41, 57, 36, 3, 'm', 1.5) . $box(41, 63, 26, 3, 'm', 1.5);
            break;

        // Styles.
        case 'style-clear':
            $in = medbeafgallery_gs_colours('#fff', '#fff', '#dfe4e8', '#8c98a4', 8);
            break;
        case 'style-clinical':
            $in = medbeafgallery_gs_colours('#f3f8fc', '#fff', '#c4d3e0', '#1555a0', 5);
            break;
        case 'style-luxury':
            $in = medbeafgallery_gs_colours('#f6f0e4', '#fffcf5', '#d5c7ae', '#725015', 3);
            break;
        case 'style-spa':
            $in = medbeafgallery_gs_colours('#f5f6ee', '#fffff8', '#cbd7c8', '#345c47', 14);
            break;
        case 'style-midnight':
            $in = medbeafgallery_gs_colours('#101b2d', '#18263a', '#425875', '#97c8fc', 8);
            break;

        // Protection.
        case 'protect-mark':
            $in = $box(26, 6, 68, 62, 'a', 5) . '<path d="M34 46l52-24" stroke="#fff" stroke-width="7" stroke-linecap="round" opacity=".55"/>' . $box(62, 57, 26, 5, 'w', 2.5);
            break;
        case 'protect-cover':
            $in = $box(26, 6, 68, 62, 'l', 5) . $box(40, 16, 40, 36, 'b', 18) . '<path d="M46 37c8-9 20-9 28 0-8 9-20 9-28 0z" fill="#fff"/>' . $circle(60, 37, 4, 'd') . '<path d="M46 47l28-20" stroke="#22364f" stroke-width="2.4" stroke-linecap="round"/>';
            break;
        case 'protect-copy':
            $in = $box(26, 6, 68, 62, 'b', 5) . $box(48, 34, 24, 19, 'd', 3) . '<path d="M53 34v-6a7 7 0 0 1 14 0v6" fill="none" stroke="#22364f" stroke-width="3"/>' . $circle(60, 43, 2.6, 'w');
            break;
    }

    return '' === $in ? '' : '<svg' . (0 === strpos($name, 'style-') ? ' class="is-colours"' : '') . ' viewBox="0 0 120 74" aria-hidden="true" focusable="false">' . $in . '</svg>';
}
