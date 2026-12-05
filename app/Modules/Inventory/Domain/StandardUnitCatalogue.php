<?php

namespace App\Modules\Inventory\Domain;

final class StandardUnitCatalogue
{
    /**
     * Stable, language-neutral codes identify Units; every display name is Hindi.
     *
     * @return list<array{name: string, unit_code: string, unit_group: string}>
     */
    public static function all(): array
    {
        return [
            ['name' => 'किलोग्राम', 'unit_code' => 'kg', 'unit_group' => 'mass'],
            ['name' => 'ग्राम', 'unit_code' => 'g', 'unit_group' => 'mass'],
            ['name' => 'मिलीग्राम', 'unit_code' => 'mg', 'unit_group' => 'mass'],
            ['name' => 'क्विंटल', 'unit_code' => 'qtl', 'unit_group' => 'mass'],
            ['name' => 'मीट्रिक टन', 'unit_code' => 't', 'unit_group' => 'mass'],
            ['name' => 'पाउंड', 'unit_code' => 'lb', 'unit_group' => 'mass'],
            ['name' => 'औंस', 'unit_code' => 'oz', 'unit_group' => 'mass'],
            ['name' => 'लीटर', 'unit_code' => 'L', 'unit_group' => 'volume'],
            ['name' => 'मिलीलीटर', 'unit_code' => 'mL', 'unit_group' => 'volume'],
            ['name' => 'किलोलीटर', 'unit_code' => 'kL', 'unit_group' => 'volume'],
            ['name' => 'मीटर', 'unit_code' => 'm', 'unit_group' => 'length'],
            ['name' => 'सेंटीमीटर', 'unit_code' => 'cm', 'unit_group' => 'length'],
            ['name' => 'मिलीमीटर', 'unit_code' => 'mm', 'unit_group' => 'length'],
            ['name' => 'फुट', 'unit_code' => 'ft', 'unit_group' => 'length'],
            ['name' => 'इंच', 'unit_code' => 'in', 'unit_group' => 'length'],
            ['name' => 'वर्ग मीटर', 'unit_code' => 'm2', 'unit_group' => 'area'],
            ['name' => 'वर्ग फुट', 'unit_code' => 'ft2', 'unit_group' => 'area'],
            ['name' => 'हेक्टेयर', 'unit_code' => 'ha', 'unit_group' => 'area'],
            ['name' => 'एकड़', 'unit_code' => 'acre', 'unit_group' => 'area'],
            ['name' => 'नग', 'unit_code' => 'pcs', 'unit_group' => 'count'],
            ['name' => 'जोड़ी', 'unit_code' => 'pair', 'unit_group' => 'count'],
            ['name' => 'दर्जन', 'unit_code' => 'doz', 'unit_group' => 'count'],
            ['name' => 'सेट', 'unit_code' => 'set', 'unit_group' => 'count'],
            ['name' => 'पैकेट', 'unit_code' => 'pkt', 'unit_group' => 'packaging'],
            ['name' => 'बैग', 'unit_code' => 'bag', 'unit_group' => 'packaging'],
            ['name' => 'बोरी', 'unit_code' => 'sack', 'unit_group' => 'packaging'],
            ['name' => 'डिब्बा', 'unit_code' => 'box', 'unit_group' => 'packaging'],
            ['name' => 'बोतल', 'unit_code' => 'btl', 'unit_group' => 'packaging'],
            ['name' => 'कैन', 'unit_code' => 'can', 'unit_group' => 'packaging'],
            ['name' => 'ड्रम', 'unit_code' => 'drum', 'unit_group' => 'packaging'],
            ['name' => 'कार्टन', 'unit_code' => 'ctn', 'unit_group' => 'packaging'],
            ['name' => 'बंडल', 'unit_code' => 'bdl', 'unit_group' => 'packaging'],
            ['name' => 'रोल', 'unit_code' => 'roll', 'unit_group' => 'packaging'],
            ['name' => 'शीट', 'unit_code' => 'sheet', 'unit_group' => 'packaging'],
            ['name' => 'पौधा', 'unit_code' => 'plant', 'unit_group' => 'agriculture'],
            ['name' => 'बीज पैकेट', 'unit_code' => 'seed-pkt', 'unit_group' => 'agriculture'],
            ['name' => 'ट्रे', 'unit_code' => 'tray', 'unit_group' => 'agriculture'],
            ['name' => 'गठ्ठर', 'unit_code' => 'bale', 'unit_group' => 'agriculture'],
        ];
    }
}
