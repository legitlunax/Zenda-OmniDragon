<?php
declare(strict_types=1);

namespace WebEngine\Backend\Commerce\Domain\Recipes\Templates;

use WebEngine\Backend\Commerce\Domain\Items\ItemCatalogService;

/**
 * Authentic MU Online crafting recipes up to Season 6.
 * All recipes are data-driven, configurable, and validated against the active Item.txt.
 */
final class Season6Templates
{
    public const CATEGORIES = [
        'official_chaos_machine' => 'Official Chaos Machine',
        'official_wings' => 'Official Wings',
        'official_events' => 'Official Event Invitations',
        'official_pets' => 'Official Pets & Mounts',
        'custom_examples' => 'Custom Examples & Utilities',
    ];

    /**
     * Get all predefined Season 6 recipe definitions.
     * @return array<string, array>
     */
    public static function all(): array
    {
        return [
            // ==========================================
            // 1. OFFICIAL CHAOS MACHINE
            // ==========================================
            's6_chaos_weapon' => [
                'code' => 's6_chaos_weapon',
                'name' => 'Chaos Weapon Combination',
                'category' => 'official_chaos_machine',
                'is_official' => true,
                'description' => 'Combines items +4 with +4 option and Jewel of Chaos to forge a Chaos Dragon Axe, Chaos Nature Bow, or Chaos Lightning Staff.',
                'base_success_rate' => 5000,
                'max_success_rate' => 10000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                    'allow_extra_ingredients' => true,
                    'luck_bonus' => 1000,
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'id' => 'base_item',
                            'group' => 0,
                            'min_index' => 0,
                            'max_index' => 31,
                            'quantity' => 1,
                            'min_level' => 4,
                            'max_level' => 15,
                            'min_additional' => 1,
                            'bonus_bps' => 500,
                            'failure_behavior' => 'BURN',
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                            'failure_behavior' => 'BURN',
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 10000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'chaos_weapon',
                            'quantity' => 1,
                            'item' => ['group' => 1, 'index' => 6, 'level' => 0, 'durability' => 80, 'skill' => true, 'luck' => false, 'additional' => 1],
                            'generation' => [
                                'level' => ['min' => 0, 'max' => 2],
                                'additional' => ['min' => 0, 'max' => 2],
                            ],
                        ],
                        'weight' => 333333,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'chaos_weapon',
                            'quantity' => 1,
                            'item' => ['group' => 4, 'index' => 6, 'level' => 0, 'durability' => 80, 'skill' => true, 'luck' => false, 'additional' => 1],
                            'generation' => [
                                'level' => ['min' => 0, 'max' => 2],
                                'additional' => ['min' => 0, 'max' => 2],
                            ],
                        ],
                        'weight' => 333333,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'chaos_weapon',
                            'quantity' => 1,
                            'item' => ['group' => 5, 'index' => 7, 'level' => 0, 'durability' => 80, 'skill' => true, 'luck' => false, 'additional' => 1],
                            'generation' => [
                                'level' => ['min' => 0, 'max' => 2],
                                'additional' => ['min' => 0, 'max' => 2],
                            ],
                        ],
                        'weight' => 333334,
                    ],
                ],
            ],

            's6_fruit' => [
                'code' => 's6_fruit',
                'name' => 'Stat Fruit Creation',
                'category' => 'official_chaos_machine',
                'is_official' => true,
                'description' => 'Combines Jewel of Chaos and Jewel of Creation to create a stat-boosting Fruit (Strength, Agility, Stamina, Energy, or Command).',
                'base_success_rate' => 9000,
                'max_success_rate' => 9000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 14,
                            'index' => 22, // Jewel of Creation
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 3000000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'fruit',
                            'quantity' => 1,
                            'item' => ['group' => 13, 'index' => 15, 'level' => 0, 'durability' => 1],
                            'generation' => [
                                'level' => ['min' => 0, 'max' => 4], // 0:Energy, 1:Stamina, 2:Agility, 3:Strength, 4:Command
                            ],
                        ],
                        'weight' => 1000,
                    ],
                ],
            ],

            's6_dinorant' => [
                'code' => 's6_dinorant',
                'name' => 'Horn of Dinorant Combination',
                'category' => 'official_pets',
                'is_official' => true,
                'description' => 'Combines 10 Horn of Uniria (each with 255 durability) and 1 Jewel of Chaos to forge a Horn of Dinorant.',
                'base_success_rate' => 7000,
                'max_success_rate' => 7000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 13,
                            'index' => 2, // Horn of Uniria
                            'quantity' => 10,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 500000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'dinorant',
                            'quantity' => 1,
                            'item' => ['group' => 13, 'index' => 3, 'level' => 0, 'durability' => 255, 'skill' => true],
                        ],
                        'weight' => 1000,
                    ],
                ],
            ],

            // ==========================================
            // 2. OFFICIAL WINGS
            // ==========================================
            's6_wings_1' => [
                'code' => 's6_wings_1',
                'name' => 'First Wings Combination (Level 1)',
                'category' => 'official_wings',
                'is_official' => true,
                'description' => 'Combines a Chaos Weapon (+4+opt4 or higher) with Jewel of Chaos to forge 1st Generation Wings (Elf, Wizard, or Knight).',
                'base_success_rate' => 5000,
                'max_success_rate' => 10000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                    'allow_extra_ingredients' => true,
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'id' => 'chaos_weapon',
                            'group' => 1,
                            'index' => 6, // Chaos Dragon Axe or Bow/Staff
                            'quantity' => 1,
                            'min_level' => 4,
                            'max_level' => 15,
                            'min_additional' => 1,
                            'bonus_bps' => 1000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 100000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings1',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 0, 'level' => 0, 'durability' => 100, 'luck' => false, 'additional' => 0], // Wings of Fairy
                            'generation' => ['additional' => ['min' => 0, 'max' => 2]],
                        ],
                        'weight' => 333333,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings1',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 1, 'level' => 0, 'durability' => 100, 'luck' => false, 'additional' => 0], // Wings of Heaven
                            'generation' => ['additional' => ['min' => 0, 'max' => 2]],
                        ],
                        'weight' => 333333,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings1',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 2, 'level' => 0, 'durability' => 100, 'luck' => false, 'additional' => 0], // Wings of Satan
                            'generation' => ['additional' => ['min' => 0, 'max' => 2]],
                        ],
                        'weight' => 333334,
                    ],
                ],
            ],

            's6_wings_2' => [
                'code' => 's6_wings_2',
                'name' => 'Second Wings Combination (Level 2)',
                'category' => 'official_wings',
                'is_official' => true,
                'description' => 'Combines 1st Generation Wings, Loch\'s Feather, Jewel of Chaos and optional Excellent items to create 2nd Generation Wings or Cape of Lord.',
                'base_success_rate' => 6000,
                'max_success_rate' => 9000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                    'allow_extra_ingredients' => true,
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'id' => 'base_wings',
                            'group' => 12,
                            'min_index' => 0,
                            'max_index' => 2, // 1st Gen Wings
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 13,
                            'index' => 14, // Loch's Feather
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 5000000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings2',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 3, 'level' => 0, 'durability' => 150], // Wings of Spirits
                        ],
                        'weight' => 200000,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings2',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 4, 'level' => 0, 'durability' => 150], // Wings of Soul
                        ],
                        'weight' => 200000,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings2',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 5, 'level' => 0, 'durability' => 150], // Wings of Dragon
                        ],
                        'weight' => 200000,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings2',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 6, 'level' => 0, 'durability' => 150], // Wings of Darkness
                        ],
                        'weight' => 200000,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings2',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 30, 'level' => 0, 'durability' => 150], // Cape of Lord
                        ],
                        'weight' => 200000,
                    ],
                ],
            ],

            's6_wings_3_feather' => [
                'code' => 's6_wings_3_feather',
                'name' => 'Third Wings - Step 1: Feather of Condor',
                'category' => 'official_wings',
                'is_official' => true,
                'description' => 'Combines 2nd Gen Wings (+9+opt4), an Ancient item (+7+opt4), Jewel of Chaos, Jewel of Creation, and 10x Jewel of Soul to produce a Feather of Condor.',
                'base_success_rate' => 4000,
                'max_success_rate' => 6000,
                'failure_behavior' => 'DOWNGRADE_STEP',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                    'downgrade_levels' => 2,
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'id' => 'wings2_material',
                            'group' => 12,
                            'min_index' => 3,
                            'max_index' => 6,
                            'quantity' => 1,
                            'min_level' => 9,
                            'min_additional' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 14,
                            'index' => 22, // Jewel of Creation
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 14,
                            'index' => 14, // Jewel of Soul x10
                            'quantity' => 10,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 10000000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'condor_feather',
                            'quantity' => 1,
                            'item' => ['group' => 13, 'index' => 53, 'level' => 0, 'durability' => 1], // Feather of Condor
                        ],
                        'weight' => 1000,
                    ],
                ],
            ],

            's6_wings_3' => [
                'code' => 's6_wings_3',
                'name' => 'Third Wings - Step 2: 3rd Generation Wings',
                'category' => 'official_wings',
                'is_official' => true,
                'description' => 'Combines Feather of Condor, Flame of Condor, an Excellent item (+9+opt4), Jewel of Chaos, Jewel of Creation, 10x Bless, and 10x Soul into 3rd Generation Wings.',
                'base_success_rate' => 3000,
                'max_success_rate' => 4000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 13,
                            'index' => 53, // Feather of Condor
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 13,
                            'index' => 52, // Flame of Condor
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 14,
                            'index' => 22, // Jewel of Creation
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 14,
                            'index' => 13, // Jewel of Bless x10
                            'quantity' => 10,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 14,
                            'index' => 14, // Jewel of Soul x10
                            'quantity' => 10,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 10000000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings3',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 36, 'level' => 0, 'durability' => 220], // Wings of Storm
                        ],
                        'weight' => 142857,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings3',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 37, 'level' => 0, 'durability' => 220], // Wings of Eternal
                        ],
                        'weight' => 142857,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings3',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 38, 'level' => 0, 'durability' => 220], // Wings of Illusion
                        ],
                        'weight' => 142857,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings3',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 39, 'level' => 0, 'durability' => 220], // Wings of Ruin
                        ],
                        'weight' => 142857,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings3',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 40, 'level' => 0, 'durability' => 220], // Cape of Emperor
                        ],
                        'weight' => 142857,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings3',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 41, 'level' => 0, 'durability' => 220], // Wing of Curse
                        ],
                        'weight' => 142857,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'wings3',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 43, 'level' => 0, 'durability' => 220], // Cape of Overrule
                        ],
                        'weight' => 142858,
                    ],
                ],
            ],

            // ==========================================
            // 3. OFFICIAL EVENT INVITATIONS
            // ==========================================
            's6_bc_invisibility_cloak' => [
                'code' => 's6_bc_invisibility_cloak',
                'name' => 'Blood Castle: Invisibility Cloak (+1 to +8)',
                'category' => 'official_events',
                'is_official' => true,
                'description' => 'Combines matching-level Blood Bone, Scroll of Archangel, and 1 Jewel of Chaos to forge an Invisibility Cloak.',
                'base_success_rate' => 8000,
                'max_success_rate' => 8000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'id' => 'blood_bone',
                            'group' => 13,
                            'index' => 16, // Blood Bone
                            'quantity' => 1,
                            'min_level' => 1,
                            'max_level' => 8,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 13,
                            'index' => 17, // Scroll of Archangel
                            'quantity' => 1,
                            'min_level' => 1,
                            'max_level' => 8,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 50000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'cloak',
                            'source' => 'blood_bone', // Inherits level from Blood Bone
                            'quantity' => 1,
                            'set' => ['group' => 13, 'index' => 18, 'durability' => 1], // Invisibility Cloak
                        ],
                        'weight' => 1000,
                    ],
                ],
            ],

            's6_ds_invitation' => [
                'code' => 's6_ds_invitation',
                'name' => 'Devil Square: Invitation (+1 to +7)',
                'category' => 'official_events',
                'is_official' => true,
                'description' => 'Combines matching-level Devil\'s Eye, Devil\'s Key, and 1 Jewel of Chaos to forge a Devil Square Invitation.',
                'base_success_rate' => 8000,
                'max_success_rate' => 8000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'id' => 'devils_eye',
                            'group' => 14,
                            'index' => 17, // Devil's Eye
                            'quantity' => 1,
                            'min_level' => 1,
                            'max_level' => 7,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 14,
                            'index' => 18, // Devil's Key
                            'quantity' => 1,
                            'min_level' => 1,
                            'max_level' => 7,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 50000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'invitation',
                            'source' => 'devils_eye', // Inherits level from Devil's Eye
                            'quantity' => 1,
                            'set' => ['group' => 14, 'index' => 19, 'durability' => 1], // Devil Square Invitation
                        ],
                        'weight' => 1000,
                    ],
                ],
            ],

            // ==========================================
            // 4. OFFICIAL FENRIR CRAFTING
            // ==========================================
            's6_fenrir_step1' => [
                'code' => 's6_fenrir_step1',
                'name' => 'Fenrir - Step 1: Piece of Horn',
                'category' => 'official_pets',
                'is_official' => true,
                'description' => 'Combines 20 Splinter of Armor, 20 Bless of Guardian, and 1 Jewel of Chaos into a Piece of Horn.',
                'base_success_rate' => 7000,
                'max_success_rate' => 7000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 13,
                            'index' => 32, // Splinter of Armor
                            'quantity' => 20,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 13,
                            'index' => 33, // Bless of Guardian
                            'quantity' => 20,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'fenrir_step1',
                            'quantity' => 1,
                            'item' => ['group' => 13, 'index' => 34, 'level' => 0, 'durability' => 1], // Piece of Horn
                        ],
                        'weight' => 1000,
                    ],
                ],
            ],

            's6_fenrir_step2' => [
                'code' => 's6_fenrir_step2',
                'name' => 'Fenrir - Step 2: Broken Horn',
                'category' => 'official_pets',
                'is_official' => true,
                'description' => 'Combines 5 Piece of Horn, 10 Claw of Beast, and 1 Jewel of Chaos into a Broken Horn.',
                'base_success_rate' => 5000,
                'max_success_rate' => 5000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 13,
                            'index' => 34, // Piece of Horn
                            'quantity' => 5,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 13,
                            'index' => 35, // Claw of Beast
                            'quantity' => 10,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'fenrir_step2',
                            'quantity' => 1,
                            'item' => ['group' => 13, 'index' => 36, 'level' => 0, 'durability' => 1], // Broken Horn
                        ],
                        'weight' => 1000,
                    ],
                ],
            ],

            's6_fenrir_step3' => [
                'code' => 's6_fenrir_step3',
                'name' => 'Fenrir - Step 3: Horn of Fenrir',
                'category' => 'official_pets',
                'is_official' => true,
                'description' => 'Combines 1 Broken Horn, 3 Jewel of Life, and 1 Jewel of Chaos into a Horn of Fenrir (Red).',
                'base_success_rate' => 3000,
                'max_success_rate' => 3000,
                'failure_behavior' => 'BURN',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'crafting',
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 13,
                            'index' => 36, // Broken Horn
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 14,
                            'index' => 16, // Jewel of Life
                            'quantity' => 3,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 12,
                            'index' => 15, // Jewel of Chaos
                            'quantity' => 1,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 10000000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'fenrir_step3',
                            'quantity' => 1,
                            'item' => ['group' => 13, 'index' => 37, 'level' => 0, 'durability' => 255, 'skill' => true], // Horn of Fenrir
                        ],
                        'weight' => 1000,
                    ],
                ],
            ],

            // ==========================================
            // 5. CUSTOM EXAMPLES & UTILITIES
            // ==========================================
            'custom_bless_bundle' => [
                'code' => 'custom_bless_bundle',
                'name' => 'Jewel Packaging: Bundle of 10 Bless',
                'category' => 'custom_examples',
                'is_official' => false,
                'description' => '[Custom] Exchanges 10 loose Jewel of Bless into a compact Bundle of Bless (10).',
                'base_success_rate' => 10000,
                'max_success_rate' => 10000,
                'failure_behavior' => 'KEEP',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'exchange',
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 14,
                            'index' => 13, // Jewel of Bless
                            'quantity' => 10,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 500000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'bundle',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 30, 'level' => 0, 'durability' => 1], // Bundle of Bless (10)
                        ],
                        'weight' => 1000,
                    ],
                ],
            ],

            'custom_soul_bundle' => [
                'code' => 'custom_soul_bundle',
                'name' => 'Jewel Packaging: Bundle of 10 Soul',
                'category' => 'custom_examples',
                'is_official' => false,
                'description' => '[Custom] Exchanges 10 loose Jewel of Soul into a compact Bundle of Soul (10).',
                'base_success_rate' => 10000,
                'max_success_rate' => 10000,
                'failure_behavior' => 'KEEP',
                'is_enabled' => true,
                'restrictions' => [
                    'workshop_type' => 'exchange',
                ],
                'components' => [
                    [
                        'role' => 'INGREDIENT',
                        'rules' => [
                            'group' => 14,
                            'index' => 14, // Jewel of Soul
                            'quantity' => 10,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'CURRENCY',
                        'rules' => [
                            'code' => 'ZEN',
                            'amount' => 500000,
                        ],
                        'weight' => 1,
                    ],
                    [
                        'role' => 'REWARD',
                        'rules' => [
                            'pool' => 'bundle',
                            'quantity' => 1,
                            'item' => ['group' => 12, 'index' => 31, 'level' => 0, 'durability' => 1], // Bundle of Soul (10)
                        ],
                        'weight' => 1000,
                    ],
                ],
            ],
        ];
    }

    /**
     * Validate an individual template against the active ItemCatalogService.
     * Items absent from Item.txt are marked invalid.
     */
    public static function validateTemplate(array $template, ?ItemCatalogService $catalog = null): array
    {
        $missingItems = [];
        $checkedItems = [];

        if ($catalog !== null && method_exists($catalog, 'active') && $catalog->active() !== null) {
            foreach ($template['components'] as $component) {
                $rules = $component['rules'] ?? [];
                if ($component['role'] === 'INGREDIENT') {
                    if (isset($rules['index'])) {
                        $g = (int)$rules['group'];
                        $i = (int)$rules['index'];
                        $key = $g . ':' . $i;
                        if (!isset($checkedItems[$key])) {
                            $itemDef = $catalog->item($g, $i);
                            if (!$itemDef) {
                                $missingItems[] = "Group {$g} Index {$i}";
                            }
                            $checkedItems[$key] = true;
                        }
                    }
                } elseif ($component['role'] === 'REWARD' && isset($rules['item'])) {
                    $item = $rules['item'];
                    $g = (int)($item['group'] ?? 0);
                    $i = (int)($item['index'] ?? 0);
                    $key = $g . ':' . $i;
                    if (!isset($checkedItems[$key])) {
                        $itemDef = $catalog->item($g, $i);
                        if (!$itemDef) {
                            $missingItems[] = "Group {$g} Index {$i}";
                        }
                        $checkedItems[$key] = true;
                    }
                }
            }
        }

        $isValid = ($missingItems === []);

        return [
            'valid' => $isValid,
            'missing_items' => $missingItems,
            'recipe' => $template,
        ];
    }
}

