<?php
declare(strict_types=1);
namespace WebEngine\Backend\Commerce\Domain\Market;

use WebEngine\Backend\Commerce\Contracts\ItemVocabularyInterface;

/**
 * The item vocabulary of a MU Online deployment.
 *
 * The names of the sixteen item groups and the excellent options an item may
 * carry are structural: they need no connection and no deployment state, so
 * this owner is built once and shared. A deployment that presents different
 * names provides its own implementation of the contract.
 */
final class ItemVocabulary implements ItemVocabularyInterface
{
    /**
     * The item groups, keyed by their group number.
     *
     * @return array<int|string,string>
     */
    public function groups(): array
    {
        return [
            0 => 'Swords',
            1 => 'Axes',
            2 => 'Maces & Scepters',
            3 => 'Spears',
            4 => 'Bows & Crossbows',
            5 => 'Staffs',
            6 => 'Shields',
            7 => 'Helms',
            8 => 'Armors',
            9 => 'Pants',
            10 => 'Gloves',
            11 => 'Boots',
            12 => 'Wings & Orbs',
            13 => 'Pets & Accessories',
            14 => 'Jewels & Misc',
            15 => 'Scrolls',
        ];
    }

    /**
     * Canonical definitions of MU Online excellent options by equipment type.
     *
     * @return array<string,array<string,mixed>>
     */
    public function excellentOptions(): array
    {
        return [
            'weapons' => [
                'label' => 'Weapons (Swords, Axes, Maces, Spears, Bows, Staves)',
                'groups' => [0, 1, 2, 3, 4, 5],
                'options' => [
                    1 => ['id' => 'wpn_edr', 'bit' => 1, 'name' => 'Excellent Damage rate +10%', 'short' => 'EDR +10%'],
                    2 => ['id' => 'wpn_lvl', 'bit' => 2, 'name' => 'Increase Damage +level/20', 'short' => 'Dmg +lvl/20'],
                    4 => ['id' => 'wpn_dmg', 'bit' => 4, 'name' => 'Increase Damage +2%', 'short' => 'Dmg +2%'],
                    8 => ['id' => 'wpn_spd', 'bit' => 8, 'name' => 'Increase Attacking speed +7', 'short' => 'Speed +7'],
                    16 => ['id' => 'wpn_life', 'bit' => 16, 'name' => 'Monster Die: Life recovery +Life/8', 'short' => 'Life +Life/8'],
                    32 => ['id' => 'wpn_mana', 'bit' => 32, 'name' => 'Monster Die: Mana recovery +Mana/8', 'short' => 'Mana +Mana/8'],
                ],
            ],
            'armors' => [
                'label' => 'Armors & Accessories (Shields, Helms, Armors, Pants, Gloves, Boots, Rings, Pendants)',
                'groups' => [6, 7, 8, 9, 10, 11, 13],
                'options' => [
                    1 => ['id' => 'arm_zen', 'bit' => 1, 'name' => 'Increase Zen After Hunt +40%', 'short' => 'Zen +40%'],
                    2 => ['id' => 'arm_dsr', 'bit' => 2, 'name' => 'Defense success rate +10%', 'short' => 'DSR +10%'],
                    4 => ['id' => 'arm_ref', 'bit' => 4, 'name' => 'Reflect damage +5%', 'short' => 'Reflect +5%'],
                    8 => ['id' => 'arm_dd', 'bit' => 8, 'name' => 'Damage decrease +4%', 'short' => 'DD +4%'],
                    16 => ['id' => 'arm_mana', 'bit' => 16, 'name' => 'Increase Mana +4%', 'short' => 'Mana +4%'],
                    32 => ['id' => 'arm_hp', 'bit' => 32, 'name' => 'Increase HP +4%', 'short' => 'HP +4%'],
                ],
            ],
            'wings' => [
                'label' => 'Wings',
                'groups' => [12],
                'options' => [
                    1 => ['id' => 'wng_ign', 'bit' => 1, 'name' => 'Ignore Defense 3%', 'short' => 'Ignore 3%'],
                    2 => ['id' => 'wng_hp', 'bit' => 2, 'name' => 'Max HP +50', 'short' => 'HP +50'],
                    4 => ['id' => 'wng_mana', 'bit' => 4, 'name' => 'Max Mana +50', 'short' => 'Mana +50'],
                ],
            ],
        ];
    }

    /**
     * The excellent options flattened into one row per option identifier.
     *
     * @return array<string,array<string,mixed>>
     */
    public function excellentOptionMap(): array
    {
        $map = [];
        foreach ($this->excellentOptions() as $type => $groupDef) {
            foreach ($groupDef['options'] as $bit => $opt) {
                $map[$opt['id']] = [
                    'id' => $opt['id'],
                    'bit' => (int)$bit,
                    'type' => $type,
                    'name' => $opt['name'],
                    'short' => $opt['short'],
                ];
            }
        }
        return $map;
    }
}
