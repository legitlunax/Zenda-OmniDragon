<?php
declare(strict_types=1);
namespace WebEngine\Backend\Database\Universal\Commerce;
final class Presets
{
    public static function profiles(): array
    {
        return ProfileVocabulary::emulatorLabels();
    }
    public static function defaults(string $profile): array
    {
        if (!isset(self::profiles()[$profile])) throw new \DomainException('Unknown commerce emulator profile.');
        $kayito = $profile === 'kayito97k';
        $spk = $profile === 'spkmobile';
        // MuDevs Season 21 stores 25-byte cells: every S21 storage column is an exact
        // multiple of 25 (5975 = 239, 6000 = 240, 2575 = 103, 800 = 32 cells).
        $bytes = $kayito ? 10 : ($profile === 'muemu' ? 16 : ($profile === 'mudevs' ? 25 : 32));
        $slots = $kayito ? 76 : ($spk ? 118 : 108);
        $charOffset = $spk ? 22 : 12;
        $charHeight = $kayito ? 8 : 12;
        $charSlots = $slots;
        $warehouseSlots = 120;
        $extWarehouseSlots = 120;
        $warehouseHeight = 15;
        if ($profile === 'mudevs') {
            // 12 equipment cells + 8x28 grid cells + 3 reserved vendor cells = 239 cells.
            $charSlots = 239;
            $charOffset = 12;
            $charHeight = 28;
            $warehouseSlots = 240;
            $extWarehouseSlots = 240;
            $warehouseHeight = 30;
        }
        $mapping = [
            'account'=>['database'=>'account','schema'=>'dbo','table'=>'MEMB_INFO','key'=>'memb___id','blocked'=>'bloc_code','personal_id'=>'sno__numb'],
            'status'=>['database'=>'account','schema'=>'dbo','table'=>'MEMB_STAT','key'=>'memb___id','online'=>'ConnectStat','disconnected_at'=>'DisConnectTM'],
            'character'=>['database'=>'game','schema'=>'dbo','table'=>'Character','key'=>'Name','owner'=>'AccountID','class'=>'Class','level'=>'cLevel','reset'=>'ResetCount','grand_reset'=>'MasterResetCount','binary'=>'Inventory','money'=>'Money','blocked'=>'CtlCode','slots'=>$charSlots,'width'=>8,'height'=>$charHeight,'offset'=>$charOffset],
            // The slot count here is the PHYSICAL length of the native blob.
            // The normal region is how much of it a vault has without the
            // extension. A 240-cell container is one 8x15 vault plus one
            // 8x15 extension area, so only the first 120 cells are usable
            // until the extension entitlement says otherwise.
            'warehouse'=>['database'=>'game','schema'=>'dbo','table'=>'warehouse','key'=>'AccountID','binary'=>'Items','money'=>'Money','password'=>'pw','slots'=>$warehouseSlots,'normal_slots'=>min($warehouseSlots,120),'width'=>8,'height'=>$warehouseHeight,'offset'=>0],
            // The additional-vault table. It is not the extension: it holds
            // separate vault identities, each with its own blob.
            'ext_warehouse'=>['database'=>'game','schema'=>'dbo','table'=>'ExtWarehouse','key'=>'AccountID','binary'=>'Items','money'=>'Money','password'=>null,'number'=>'Number','slots'=>$extWarehouseSlots,'normal_slots'=>min($extWarehouseSlots,120),'width'=>8,'height'=>$warehouseHeight,'offset'=>0,'enabled'=>false],
        ];
        $gameDb = 'MuOnline';
        $accDb = 'Me_MuOnline';
        return [
            'profile'=>$profile,'enabled'=>false,'format_verified'=>false,'allow_unreviewed_serial_allocator'=>false,'game_database'=>$gameDb,'account_database'=>$accDb,
            'item_bytes'=>$bytes,'codec'=>$kayito?'kayito97k-10':($bytes===16?'muemu-16':($bytes===25?'mudevs-25':'custom-32')),
            'disconnect_grace_seconds'=>60,'mappings'=>$mapping,'currencies'=>[],
            'serial'=>['schema'=>'dbo','procedure'=>'WZ_GetItemSerial','column'=>'ItemSerial','argument'=>null,'bits'=>$bytes===32?64:32],
            'disconnect_procedure'=>['schema'=>'dbo','procedure'=>'WZ_DISCONNECT_MEMB'],
            'offline_activity'=>[],
            // Nothing is declared about vaults until a deployment declares
            // it. A guessed column name once granted vaults that no
            // evidence supported.
            'multi_warehouse'=>[
                'model'=>'',
                'state_table'=>'',
                'state_schema'=>'dbo',
                'state_key_column'=>'',
                'active_vault_column'=>null,
                'vault_count_column'=>null,
                'max_vaults'=>5,
                'default_unlocked'=>1,
                'chunking'=>['enabled'=>false,'chunk_slots'=>null],
            ],
            // The extension is off until a deployment declares it, and even
            // then it needs a reviewed entitlement source per account.
            'warehouse_extension'=>[
                'supported'=>false,
                'entitlement'=>[
                    'kind'=>'none',
                    'database'=>'game',
                    'schema'=>'dbo',
                    'table'=>'',
                    'key_column'=>'',
                    'value_column'=>'',
                    'expires_column'=>'',
                    'value_means'=>'',
                ],
            ],
            'codec_layout'=>$spk?['id'=>'muemu16-serial64-tailff-v1']:($profile==='mudevs'?['id'=>'mudevs-s21-25byte-v1']:[]),
            'capabilities'=>['max_level'=>$kayito?11:15,'max_item_level'=>$kayito?11:15,'groups'=>16,'index_limit'=>$kayito?32:512,'max_item_index'=>$kayito?31:511,'serial_bytes'=>$bytes===32?8:4,
                'classes'=>$kayito?[0,1,16,17,32,33,48]:[0,1,2,3,16,17,18,19,32,33,34,35,48,50,51,64,65,66,67,80,81,82,83,96,97,98,99],
                'options'=>$kayito?['skill','luck','excellent','additional']:['skill','luck','excellent','additional','ancient','harmony','option380','sockets'],
                'supported_options'=>$kayito?['skill','luck','excellent','additional']:['skill','luck','excellent','additional','ancient','harmony','option380','sockets'],
                // Extended binary formats require a reviewed codec, not a column-width guess.
                // A writer needs a reviewed layout. The 25-byte Season 21 cell has no
                // verified writer yet, so that profile stays read-only.
                'write_supported'=>in_array($profile,['kayito97k','muemu'],true)],
        ];
    }
}
