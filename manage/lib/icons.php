<?php
// Service icons. The picker offers two sets: Bootstrap Icons ("bi") and Font Awesome Free
// solid ("fa"). The database stores "set:name", for example "bi:house-door-fill" or
// "fa:paint-roller". A bare name with no prefix is read as Bootstrap Icons, and an older
// value such as a typed emoji is still displayed as text.
//
// To offer another icon, add "name" => "search keywords" to the list for its set. Check the
// name exists in the set's stylesheet under assets/vendor/ (look for .bi-NAME or .fa-NAME).
// Font Awesome icons must be free solid icons; brand icons will not display.

function iconSets(): array {
    return [
        'bi' => ['label' => 'Bootstrap Icons', 'classes' => 'bi bi-',
                 'css'   => ['bootstrap-icons/bootstrap-icons.min.css']],
        'fa' => ['label' => 'Font Awesome',    'classes' => 'fa-solid fa-',
                 'css'   => ['fontawesome/css/fontawesome.min.css', 'fontawesome/css/solid.min.css']],
    ];
}

function bootstrapIconList(): array {
    return [
        // Buildings
        'house-door-fill'     => 'house home residential door',
        'house-fill'          => 'house home residential',
        'houses-fill'         => 'houses neighborhood community homes',
        'building'            => 'building commercial office business',
        'buildings-fill'      => 'buildings commercial city offices',
        'building-fill'       => 'building commercial office tower',
        'shop'                => 'shop store retail storefront',
        'shop-window'         => 'shop window storefront retail',
        // Water
        'droplet'             => 'water drop irrigation washing',
        'droplet-fill'        => 'water drop irrigation washing',
        'droplet-half'        => 'water drop half level',
        'water'               => 'water waves wash pressure',
        'moisture'            => 'moisture water drops irrigation',
        'cloud-rain-fill'     => 'rain cloud sprinkler irrigation',
        'cloud-drizzle-fill'  => 'drizzle rain sprinkler irrigation',
        'umbrella-fill'       => 'umbrella rain weather',
        // Plants
        'tree-fill'           => 'tree landscape lawn yard',
        'tree'                => 'tree landscape lawn yard',
        'flower1'             => 'flower landscape garden',
        'flower2'             => 'flower landscape garden',
        'flower3'             => 'flower landscape garden',
        'sun-fill'            => 'sun outdoor weather',
        // Paint and finish
        'paint-bucket'        => 'paint bucket painting',
        'brush-fill'          => 'brush paint painting',
        'brush'               => 'brush paint painting',
        'palette-fill'        => 'palette paint color painting',
        'palette2'            => 'palette paint color',
        'easel-fill'          => 'easel paint art',
        'eyedropper'          => 'eyedropper color paint',
        'bucket-fill'         => 'bucket coating sealer epoxy',
        'bucket'              => 'bucket coating sealer epoxy',
        'layers-fill'         => 'layers coating floor epoxy sealing',
        // Surfaces
        'grid-3x3-gap-fill'   => 'grid floor tile epoxy garage',
        'grid-fill'           => 'grid floor tile',
        'grid-3x3'            => 'grid floor tile',
        'bricks'              => 'bricks pavers masonry wall',
        'rulers'              => 'ruler measure size',
        // Tools
        'hammer'              => 'hammer repair construction',
        'tools'               => 'tools repair maintenance',
        'wrench-adjustable'   => 'wrench repair maintenance',
        'wrench'              => 'wrench repair maintenance',
        'screwdriver'         => 'screwdriver repair install',
        'gear-fill'           => 'gear settings maintenance',
        'scissors'            => 'scissors trimming cutting hedge',
        'plug-fill'           => 'plug electrical power',
        'lightbulb-fill'      => 'light bulb lighting',
        'key-fill'            => 'key lock access property',
        'lock-fill'           => 'lock security gate',
        'signpost-fill'       => 'sign signpost',
        'cone-striped'        => 'cone construction work',
        // Vehicles and delivery
        'truck'               => 'truck delivery hauling',
        'truck-flatbed'       => 'truck flatbed hauling',
        'car-front-fill'      => 'car vehicle driveway auto',
        'box-seam-fill'       => 'box package supplies',
        'basket-fill'         => 'basket supplies',
        'recycle'             => 'recycle waste cleanup',
        'trash3-fill'         => 'trash waste cleanup removal',
        // Trust and value
        'shield-check'        => 'shield insured protection',
        'shield-fill-check'   => 'shield insured protection',
        'shield-fill'         => 'shield insured protection',
        'award-fill'          => 'award quality guarantee ribbon',
        'patch-check-fill'    => 'badge verified quality guarantee',
        'stars'               => 'stars quality sparkle clean',
        'star-fill'           => 'star quality rating',
        'check-circle-fill'   => 'check done complete',
        'clock-fill'          => 'clock time on time',
        'clock'               => 'clock time on time',
        'tag-fill'            => 'price tag value',
        'tags-fill'           => 'price tags value',
        'currency-dollar'     => 'dollar money price',
        'cash-coin'           => 'cash money payment',
        // Weather and misc
        'snow2'               => 'snow winter cold',
        'thermometer-sun'     => 'heat temperature summer',
        'wind'                => 'wind air blowing',
        'lightning-charge-fill' => 'lightning power fast electric',
        'fire'                => 'fire heat',
        'fan'                 => 'fan air ventilation',
        'speedometer2'        => 'speed fast gauge pressure',
        'sliders'             => 'sliders settings',
    ];
}

function fontAwesomeIconList(): array {
    return [
        // Buildings
        'house'                 => 'house home residential',
        'house-chimney'         => 'house home residential chimney',
        'house-chimney-window'  => 'house home residential window',
        'building'              => 'building commercial office business',
        'warehouse'             => 'warehouse commercial industrial storage',
        'shop'                  => 'shop store retail storefront',
        'store'                 => 'store shop retail storefront',
        'city'                  => 'city commercial buildings downtown',
        // Water and cleaning
        'droplet'               => 'water drop wash irrigation',
        'faucet'                => 'faucet water tap spigot',
        'faucet-drip'           => 'faucet water drip tap irrigation',
        'water'                 => 'water waves wash',
        'shower'                => 'shower water spray wash',
        'hand-holding-droplet'  => 'water drop hand conserve irrigation',
        'cloud-rain'            => 'rain cloud sprinkler irrigation',
        'bucket'                => 'bucket pail wash',
        'spray-can'             => 'spray can paint wash',
        'spray-can-sparkles'    => 'spray can clean sparkle wash',
        'soap'                  => 'soap clean wash',
        'pump-soap'             => 'soap pump clean wash',
        'broom'                 => 'broom sweep clean',
        'hand-sparkles'         => 'clean sparkle hand',
        'wand-magic-sparkles'   => 'sparkle clean magic shine',
        // Plants and outdoors
        'tree'                  => 'tree landscape lawn yard',
        'seedling'              => 'seedling plant landscape garden grow',
        'leaf'                  => 'leaf landscape plant garden lawn',
        'mountain'              => 'mountain outdoor grade terrain',
        'sun'                   => 'sun outdoor weather',
        // Paint and finish
        'paint-roller'          => 'paint roller painting wall',
        'paintbrush'            => 'paintbrush paint painting',
        'brush'                 => 'brush paint painting',
        'palette'               => 'palette paint color painting',
        'fill-drip'             => 'paint fill drip coating epoxy',
        // Tools and work
        'hammer'                => 'hammer repair construction',
        'screwdriver-wrench'    => 'tools repair maintenance screwdriver wrench',
        'wrench'                => 'wrench repair maintenance',
        'toolbox'               => 'toolbox tools repair maintenance',
        'trowel'                => 'trowel masonry concrete',
        'trowel-bricks'         => 'trowel bricks masonry pavers',
        'ruler-combined'        => 'ruler measure size',
        'ruler'                 => 'ruler measure size',
        'helmet-safety'         => 'helmet hard hat safety construction',
        'person-digging'        => 'digging shovel excavation install',
        'gears'                 => 'gears settings machinery',
        'gear'                  => 'gear settings maintenance',
        'fan'                   => 'fan air ventilation',
        'plug'                  => 'plug electrical power',
        'lightbulb'             => 'light bulb lighting',
        'bolt'                  => 'bolt lightning power fast electric',
        // Vehicles
        'truck'                 => 'truck delivery hauling',
        'truck-pickup'          => 'pickup truck work vehicle',
        'car'                   => 'car vehicle driveway auto',
        'trailer'               => 'trailer hauling equipment',
        'tractor'               => 'tractor mowing landscape equipment',
        'road'                  => 'road driveway asphalt pavement',
        // Surfaces
        'table-cells'           => 'grid floor tile epoxy garage',
        'border-all'            => 'grid floor tile',
        'layer-group'           => 'layers coating floor epoxy sealing',
        // Trust and value
        'shield-halved'         => 'shield insured protection',
        'shield'                => 'shield insured protection',
        'certificate'           => 'certificate quality guarantee badge',
        'award'                 => 'award quality guarantee ribbon',
        'medal'                 => 'medal quality guarantee',
        'star'                  => 'star quality rating',
        'circle-check'          => 'check done complete',
        'check'                 => 'check done complete',
        'clock'                 => 'clock time on time',
        'tag'                   => 'price tag value',
        'tags'                  => 'price tags value',
        'dollar-sign'           => 'dollar money price',
        'money-bill'            => 'cash money payment',
        'handshake'             => 'handshake deal trust partner',
        'thumbs-up'             => 'thumbs up approval quality',
        'bullseye'              => 'target goal precision',
        'gauge-high'            => 'gauge speed pressure fast',
        'fire-extinguisher'     => 'fire extinguisher safety',
        // Weather and misc
        'snowflake'             => 'snow winter cold',
        'wind'                  => 'wind air blowing',
        'temperature-high'      => 'heat temperature summer',
        'umbrella'              => 'umbrella rain weather',
        'recycle'               => 'recycle waste cleanup',
        'trash-can'             => 'trash waste cleanup removal',
        'key'                   => 'key lock access property',
        'lock'                  => 'lock security gate',
        'sign-hanging'          => 'sign hanging',
    ];
}

// Every pickable icon: "set:name" => "search keywords".
function serviceIconList(): array {
    $all = [];
    foreach (bootstrapIconList() as $n => $k)   $all['bi:' . $n] = $k;
    foreach (fontAwesomeIconList() as $n => $k) $all['fa:' . $n] = $k;
    return $all;
}

// ['bi'|'fa', 'name'] for "bi:name", "fa:name" or a bare name; null for anything else.
function parseServiceIcon(string $icon): ?array {
    if (preg_match('/^(?:(bi|fa):)?([a-z0-9][a-z0-9-]{0,40})$/', trim($icon), $m)) {
        return [$m[1] !== '' ? $m[1] : 'bi', $m[2]];
    }
    return null;
}

// "set:name" for a recognised icon, otherwise the trimmed original value.
function normalizeServiceIcon(string $icon): string {
    $p = parseServiceIcon($icon);
    return $p ? $p[0] . ':' . $p[1] : trim($icon);
}

function isPickableServiceIcon(string $icon): bool {
    return array_key_exists(normalizeServiceIcon($icon), serviceIconList());
}

// "Bootstrap Icons · house-door-fill", or '' when not a recognised icon.
function serviceIconLabel(string $icon): string {
    $p = parseServiceIcon($icon);
    return $p ? iconSets()[$p[0]]['label'] . ' · ' . $p[1] : '';
}

// HTML for a service icon. Recognised icons render as an icon-font glyph; older values (a
// typed emoji or symbol) print as escaped text so nothing breaks.
function renderServiceIcon(?string $icon): string {
    $icon = trim((string)$icon);
    if ($icon === '') return '';
    $p = parseServiceIcon($icon);
    if ($p) {
        return '<i class="' . iconSets()[$p[0]]['classes'] . $p[1] . '" aria-hidden="true"></i>';
    }
    return '<span class="icon-glyph">' . htmlspecialchars($icon, ENT_QUOTES, 'UTF-8') . '</span>';
}

// Which icon sets a list of stored icon values needs, e.g. ['bi', 'fa'].
function serviceIconSetsUsed(array $icons): array {
    $used = [];
    foreach ($icons as $icon) {
        $p = parseServiceIcon((string)$icon);
        if ($p) $used[$p[0]] = true;
    }
    return array_keys($used);
}

// <link> tags for the given sets. $base is the URL of the assets/vendor folder.
function iconStylesheetTags(array $sets, string $base): string {
    $out = '';
    foreach ($sets as $set) {
        foreach (iconSets()[$set]['css'] ?? [] as $file) {
            $out .= '<link rel="stylesheet" href="' . htmlspecialchars(rtrim($base, '/') . '/' . $file, ENT_QUOTES, 'UTF-8') . '">' . "\n";
        }
    }
    return $out;
}
