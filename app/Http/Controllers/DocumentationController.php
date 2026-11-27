<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentationController extends Controller
{
    public const DOCUMENT_PATHS = [
        'THE_IRON_GUILD.md' => 'docs/player/THE_IRON_GUILD.md',
        'COMBAT_AND_STATS.md' => 'docs/player/COMBAT_AND_STATS.md',
        'WORLD.md' => 'docs/player/WORLD.md',
        'QUEST.md' => 'docs/player/QUEST.md',
        'DUNGEON_BOSSES.md' => 'docs/player/DUNGEON_BOSSES.md',
        'EQUIPMENT.md' => 'docs/player/EQUIPMENT.md',
        'MATERIALS.md' => 'docs/player/MATERIALS.md',
        'CHANGELOG.md' => 'CHANGELOG.md',
    ];

    public function show(string $document): JsonResponse
    {
        abort_unless(app()->isLocal(), 404);

        abort_unless(isset(self::DOCUMENT_PATHS[$document]), 404);
        $path = base_path(self::DOCUMENT_PATHS[$document]);
        abort_unless(is_file($path), 404);

        $markdown = file_get_contents($path);

        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                'id_prefix' => '',
                'fragment_prefix' => '',
                'insert' => 'none',
                'apply_id_to_heading' => true,
            ],
        ], [new HeadingPermalinkExtension]);

        $html = str_replace(
            [
                'href="../../CHANGELOG.md"',
                'src="../../resources/images/veyrland-continent.png"',
            ],
            [
                'href="CHANGELOG.md"',
                'src="'.route('docs.world-map', absolute: false).'"',
            ],
            $html,
        );

        $html = preg_replace(
            '~<a href="(?:\.\./\.\./app/|docs/developer/)[^"]+">([^<]+)</a>~',
            '$1',
            $html
        );

        $titles = array_combine(
            array_keys(self::DOCUMENT_PATHS),
            array_map(
                static fn (string $file): string => Str::headline(
                    strtolower(pathinfo($file, PATHINFO_FILENAME))
                ),
                array_keys(self::DOCUMENT_PATHS)
            )
        );

        return response()->json([
            'titles' => $titles,
            'document' => $document,
            'html' => $html,
        ]);
    }

    public function worldMap(): BinaryFileResponse
    {
        abort_unless(app()->isLocal(), 404);

        return response()->file(resource_path('images/veyrland-continent.png'));
    }
}
