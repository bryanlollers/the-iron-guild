<?php

namespace App\Game\Roster;

class AdventurerNames
{
    private const NAMES = [
        'Alden Reed', 'Anwen March', 'Briar Fen', 'Cora Ash', 'Dain Mercer', 'Edda Flint',
        'Fenn Alder', 'Iona Vale', 'Jory Pike', 'Lark Rowan', 'Leif Wren', 'Mara Voss',
        'Nessa Thorn', 'Orin Hale', 'Rowan Beck', 'Sable Grey', 'Tamsin Ward', 'Ysra Holt',
    ];

    private const GIVEN_NAMES = [
        // Existing names
        'Adela', 'Alaric', 'Alis', 'Alysanne', 'Astrid', 'Beren', 'Bran', 'Brynja',
        'Cadel', 'Cedric', 'Dagna', 'Delwyn', 'Edric', 'Elara', 'Elowen', 'Elspeth',
        'Ewan', 'Freya', 'Gareth', 'Gisla', 'Gwen', 'Hadrian', 'Hester', 'Isolde',
        'Kael', 'Kelda', 'Linnea', 'Lucan', 'Merryn', 'Niall', 'Oswin', 'Petra',
        'Roderick', 'Sabine', 'Soren', 'Thea', 'Torin', 'Una', 'Wulfric', 'Yvette',

        // Additional names
        'Aedric', 'Aelwyn', 'Agnes', 'Ailith', 'Aldric', 'Althea',
        'Amara', 'Ansel', 'Arden', 'Arlen', 'Arvid', 'Audra',
        'Baldric', 'Bastian', 'Beatrix', 'Brenna', 'Caelan', 'Cassian',
        'Catrin', 'Cerys', 'Corvin', 'Darian', 'Davin', 'Deryn',
        'Eamon', 'Eira', 'Eldric', 'Eleri', 'Emrys', 'Erland',
        'Falk', 'Fiora', 'Garran', 'Gisela', 'Godric', 'Greta',
        'Halric', 'Hilda', 'Idris', 'Ilona', 'Ingrid', 'Ivar',
        'Joran', 'Kieran', 'Leona', 'Liora', 'Lorcan', 'Maelis',
        'Marek', 'Matilda', 'Morwen', 'Nerys', 'Odran', 'Oriana',
        'Ragnar', 'Rhea', 'Ronan', 'Selene', 'Thalia', 'Viggo',
    ];

    private const FAMILY_NAMES = [
        // Existing names
        'Amberford', 'Blackbriar', 'Bramble', 'Copperbrook', 'Dunmere', 'Eastwatch',
        'Fairweather', 'Fernwick', 'Frostmere', 'Goldleaf', 'Hawthorne', 'Ironwood',
        'Kestrel', 'Moorland', 'Nightingale', 'Oakwell', 'Rook', 'Silverbrook',
        'Stonecross', 'Swiftwater', 'Underhill', 'Westmere', 'Whitethorn', 'Wolfsden',

        // Additional names
        'Ashbourne', 'Ashcroft', 'Ashfield', 'Ashford',
        'Barrow', 'Bearwood', 'Birchwood', 'Blackford',
        'Blackmoor', 'Blackthorn', 'Briarwood', 'Brightwell',
        'Brookfield', 'Cinderbrook', 'Clearwater', 'Coldwell',
        'Crowhurst', 'Crowley', 'Dale', 'Darkwater',
        'Deepwood', 'Dunford', 'Duskwood', 'Elderbrook',
        'Elderwood', 'Emberfall', 'Fairbrook', 'Fairfield',
        'Falconer', 'Farleigh', 'Fellwood', 'Fenwick',
        'Flintwood', 'Foxglove', 'Foxwood', 'Frostwood',
        'Glenbrook', 'Goldcrest', 'Greybrook', 'Greyford',
        'Greymoor', 'Grimshaw', 'Hartwood', 'Hazelwood',
        'Highfield', 'Hillcrest', 'Hollowbrook', 'Holloway',
        'Ironbrook', 'Ironfield', 'Kingswell', 'Lakewood',
        'Longford', 'Marshwood', 'Meadowcroft', 'Millward',
        'Mistwood', 'Northbrook', 'Northwood', 'Oakheart',
        'Oakridge', 'Oldfield', 'Ravencrest', 'Ravenwood',
        'Redbrook', 'Redfield', 'Riverwood', 'Rosewood',
        'Silverthorn', 'Snowbrook', 'Southwell', 'Stonebridge',
        'Stonefield', 'Thornfield', 'Westbrook', 'Windmere',
    ];

    public static function pool(): array
    {
        $names = self::NAMES;

        foreach (self::GIVEN_NAMES as $given) {
            foreach (self::FAMILY_NAMES as $family) {
                $names[] = "$given $family";
            }
        }

        return $names;
    }

    public static function familyNames(): array
    {
        return self::FAMILY_NAMES;
    }
}
