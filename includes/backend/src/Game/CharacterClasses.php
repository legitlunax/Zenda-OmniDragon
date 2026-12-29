<?php
declare(strict_types=1);
namespace WebEngine\Backend\Game;

/**
 * The character class vocabulary of the platform: the one owner of the display
 * name, the short code and the avatar of every MU Online class code.
 *
 * The activated draft owns the class content of a deployment. A draft that was
 * created without reviewed display content carries the neutral numeric
 * placeholders of the draft creator ("Class 16"). This vocabulary replaces
 * those placeholders with the standard English MU Online class names, so no
 * page ever publishes a numeric placeholder as a class name. A name the
 * deployment reviewed always wins, and a class code outside this catalog keeps
 * the neutral label of its own content.
 *
 * The catalog is display content only. It never carries base statistics, so it
 * can never decide the outcome of a mutation.
 */
final class CharacterClasses
{
    /** The neutral labels the draft creator writes when no reviewed content exists. */
    private const PLACEHOLDER = '/\AClass \d+\z/D';

    /** The default avatar of a class code outside this catalog. */
    private const DEFAULT_AVATAR = 'avatar.jpg';

    /** code => [name, short, avatar, family]. */
    private const CATALOG = [
        0 => ['Dark Wizard', 'DW', 'dw.jpg', 0],
        1 => ['Soul Master', 'SM', 'dw.jpg', 0],
        2 => ['Grand Master', 'GM', 'dw.jpg', 0],
        3 => ['Grand Master', 'GM', 'dw.jpg', 0],
        7 => ['Soul Wizard', 'SW', 'dw.jpg', 0],
        15 => ['Darkness Wizard', 'DSW', 'dw.jpg', 0],
        16 => ['Dark Knight', 'DK', 'dk.jpg', 16],
        17 => ['Blade Knight', 'BK', 'dk.jpg', 16],
        18 => ['Blade Master', 'BM', 'dk.jpg', 16],
        19 => ['Blade Master', 'BM', 'dk.jpg', 16],
        23 => ['Dragon Knight', 'DGK', 'dk.jpg', 16],
        31 => ['Ignition Knight', 'IGK', 'dk.jpg', 16],
        32 => ['Fairy Elf', 'ELF', 'elf.jpg', 32],
        33 => ['Muse Elf', 'ME', 'elf.jpg', 32],
        34 => ['High Elf', 'HE', 'elf.jpg', 32],
        35 => ['High Elf', 'HE', 'elf.jpg', 32],
        39 => ['Noble Elf', 'NE', 'elf.jpg', 32],
        47 => ['Royal Elf', 'RYE', 'elf.jpg', 32],
        48 => ['Magic Gladiator', 'MG', 'mg.jpg', 48],
        49 => ['Duel Master', 'DM', 'mg.jpg', 48],
        50 => ['Duel Master', 'DM', 'mg.jpg', 48],
        54 => ['Magic Knight', 'MK', 'mg.jpg', 48],
        62 => ['Duple Knight', 'DPK', 'mg.jpg', 48],
        64 => ['Dark Lord', 'DL', 'dl.jpg', 64],
        65 => ['Lord Emperor', 'LE', 'dl.jpg', 64],
        66 => ['Lord Emperor', 'LE', 'dl.jpg', 64],
        67 => ['Empire Lord', 'EL', 'dl.jpg', 64],
        70 => ['Empire Lord', 'EL', 'dl.jpg', 64],
        78 => ['Force Emperor', 'FCE', 'dl.jpg', 64],
        80 => ['Summoner', 'SUM', 'sum.jpg', 80],
        81 => ['Bloody Summoner', 'BS', 'sum.jpg', 80],
        82 => ['Dimension Master', 'DSM', 'sum.jpg', 80],
        83 => ['Dimension Master', 'DSM', 'sum.jpg', 80],
        87 => ['Dimension Summoner', 'DS', 'sum.jpg', 80],
        95 => ['Endless Summoner', 'ESUM', 'sum.jpg', 80],
        96 => ['Rage Fighter', 'RF', 'rf.jpg', 96],
        97 => ['Fist Master', 'FM', 'rf.jpg', 96],
        98 => ['Fist Master', 'FM', 'rf.jpg', 96],
        99 => ['Fist Blazer', 'FB', 'rf.jpg', 96],
        102 => ['Fist Blazer', 'FB', 'rf.jpg', 96],
        110 => ['Bloody Fighter', 'BF', 'rf.jpg', 96],
        112 => ['Grow Lancer', 'GL', 'gl.jpg', 112],
        114 => ['Mirage Lancer', 'ML', 'gl.jpg', 112],
        115 => ['Mirage Lancer', 'ML', 'gl.jpg', 112],
        118 => ['Shining Lancer', 'SL', 'gl.jpg', 112],
        126 => ['Arcane Lancer', 'AL', 'gl.jpg', 112],
        128 => ['Rune Mage', 'RW', 'rw.jpg', 128],
        129 => ['Rune Spell Master', 'RSM', 'rw.jpg', 128],
        130 => ['Grand Rune Master', 'RSM', 'rw.jpg', 128],
        131 => ['Grand Rune Master', 'GRM', 'rw.jpg', 128],
        135 => ['Majestic Rune Wizard', 'MRW', 'rw.jpg', 128],
        143 => ['Infinity Rune Wizard', 'IRW', 'rw.jpg', 128],
        144 => ['Slayer', 'SLR', 'sl.jpg', 144],
        145 => ['Royal Slayer', 'SLRR', 'sl.jpg', 144],
        146 => ['Master Slayer', 'MSLR', 'sl.jpg', 144],
        147 => ['Master Slayer', 'MSLR', 'sl.jpg', 144],
        151 => ['Slaughterer', 'SLTR', 'sl.jpg', 144],
        159 => ['Rogue Slayer', 'RS', 'sl.jpg', 144],
        160 => ['Gun Crusher', 'GC', 'gc.jpg', 160],
        161 => ['Gun Breaker', 'GB', 'gc.jpg', 160],
        163 => ['Master Gun Breaker', 'MGB', 'gc.jpg', 160],
        167 => ['Heist Gun Crusher', 'HGC', 'gc.jpg', 160],
        175 => ['Magnus Gun Crusher', 'MGC', 'gc.jpg', 160],
        176 => ['Light Wizard', 'LIW', 'liw.jpg', 176],
        177 => ['Light Master', 'LIM', 'liw.jpg', 176],
        179 => ['Shining Wizard', 'SHW', 'liw.jpg', 176],
        183 => ['Luminous Wizard', 'LUW', 'liw.jpg', 176],
        191 => ['Glory Wizard', 'GLW', 'liw.jpg', 176],
        192 => ['Lemuria Mage', 'LEM', 'lem.jpg', 192],
        193 => ['Warmage', 'WAM', 'lem.jpg', 192],
        195 => ['Archmage', 'ARM', 'lem.jpg', 192],
        199 => ['Mystic Mage', 'MYM', 'lem.jpg', 192],
        207 => ['Battle Mage', 'BAM', 'lem.jpg', 192],
        208 => ['Illusion Knight', 'IK', 'ik.jpg', 208],
        209 => ['Mirage Knight', 'MIK', 'ik.jpg', 208],
        211 => ['Illusion Master', 'IM', 'ik.jpg', 208],
        215 => ['Mystic Knight', 'MYK', 'ik.jpg', 208],
        223 => ['Phantom Pain Knight', 'PPK', 'ik.jpg', 208],
        224 => ['Alchemist', 'ALC', 'alc.jpg', 224],
        225 => ['Alchemic Magician', 'ALMN', 'alc.jpg', 224],
        227 => ['Alchemic Master', 'ALMTR', 'alc.jpg', 224],
        231 => ['Alchemic Force', 'ALFC', 'alc.jpg', 224],
        239 => ['Creator', 'CRE', 'alc.jpg', 224],
        240 => ['Crusader', 'CRU', 'cru.jpg', 240],
        241 => ['Impact Crusader', 'ICRU', 'cru.jpg', 240],
        243 => ['Master Paladin', 'MPAL', 'cru.jpg', 240],
        247 => ['Sacred Paladin', 'SPAL', 'cru.jpg', 240],
        255 => ['Templar Commander', 'TCOM', 'cru.jpg', 240],
    ];

    private function __construct() {}

    /** The canonical vocabulary: code => [name, short, avatar, family]. */
    public static function catalog(): array
    {
        return self::CATALOG;
    }

    /** True when a label is a neutral numeric placeholder instead of a class name. */
    public static function isPlaceholder(?string $name): bool
    {
        return $name !== null && $name !== '' && preg_match(self::PLACEHOLDER, $name) === 1;
    }

    /**
     * The display entry of a class code.
     *
     * @param array $deployment the class content of the deployment (code => entry)
     * @return array{name:string,short:string,image:string,family:int,code:int,placeholder:bool}
     */
    public static function resolve(int $code, array $deployment = []): array
    {
        $entry = $deployment[$code] ?? $deployment[(string)$code] ?? null;
        $entry = is_array($entry) ? $entry : [];
        $name = (string)($entry[0] ?? '');
        $short = (string)($entry[1] ?? '');
        $image = (string)($entry[2] ?? '');
        $canonical = self::CATALOG[$code] ?? null;

        if ($name !== '' && !self::isPlaceholder($name)) {
            // A reviewed name always wins. Only the missing parts are completed.
            if ($short === '' && $canonical !== null) {
                $short = $canonical[1];
            }
            if ($image === '' && $canonical !== null) {
                $image = $canonical[2];
            }
            return [
                'name' => $name,
                'short' => $short !== '' ? $short : 'C' . $code,
                'image' => $image !== '' ? $image : self::DEFAULT_AVATAR,
                'family' => $canonical !== null ? $canonical[3] : intdiv($code, 16) * 16,
                'code' => $code,
                'placeholder' => false,
            ];
        }

        if ($canonical !== null) {
            return [
                'name' => $canonical[0],
                'short' => $canonical[1],
                'image' => $canonical[2],
                'family' => $canonical[3],
                'code' => $code,
                'placeholder' => false,
            ];
        }

        return [
            'name' => $name !== '' ? $name : 'Class ' . $code,
            'short' => $short !== '' ? $short : 'C' . $code,
            'image' => $image !== '' ? $image : self::DEFAULT_AVATAR,
            'family' => intdiv($code, 16) * 16,
            'code' => $code,
            'placeholder' => true,
        ];
    }

    /** The display name of a class code. */
    public static function name(int $code, array $deployment = []): string
    {
        return self::resolve($code, $deployment)['name'];
    }

    /** The short code of a class code. */
    public static function short(int $code, array $deployment = []): string
    {
        return self::resolve($code, $deployment)['short'];
    }

    /** The avatar file of a class code. */
    public static function image(int $code, array $deployment = []): string
    {
        return self::resolve($code, $deployment)['image'];
    }

    /** The family (base class) of a class code. */
    public static function family(int $code, array $deployment = []): int
    {
        return self::resolve($code, $deployment)['family'];
    }

    /**
     * The base classes of the vocabulary: family code => class name.
     *
     * @return array<int,string>
     */
    public static function families(): array
    {
        $families = [];
        foreach (self::CATALOG as $code => $entry) {
            if ((int)$code % 16 === 0) {
                $families[(int)$code] = $entry[0];
            }
        }
        return $families;
    }
}
