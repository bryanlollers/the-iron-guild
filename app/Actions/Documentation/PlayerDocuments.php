<?php

namespace App\Actions\Documentation;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;

/**
 * Player-facing documents rendered as safe HTML. Only player guides and the changelog are served;
 * governing and developer documents are internal and must never be added here.
 */
final class PlayerDocuments
{
    /** Documents served at /docs, keyed by their public name. */
    public const array DOCUMENTS = [
        'THE_IRON_GUILD.md' => 'docs/player/THE_IRON_GUILD.md',
        'COMBAT_AND_STATS.md' => 'docs/player/COMBAT_AND_STATS.md',
        'WORLD.md' => 'docs/player/WORLD.md',
        'QUEST.md' => 'docs/player/QUEST.md',
        'DUNGEON_BOSSES.md' => 'docs/player/DUNGEON_BOSSES.md',
        'EQUIPMENT.md' => 'docs/player/EQUIPMENT.md',
        'MATERIALS.md' => 'docs/player/MATERIALS.md',
        'CHANGELOG.md' => 'CHANGELOG.md',
    ];

    private const string GUILD_NEWS = 'docs/player/GUILD_NEWS.md';

    /** Raw HTML in the source is stripped and unsafe links are dropped for every rendered document. */
    private const array SAFE_MARKDOWN = [
        'html_input' => 'strip',
        'allow_unsafe_links' => false,
    ];

    /** @return array{titles: array<string, string>, document: string, html: string}|null null when the document is not served */
    public function show(string $document): ?array
    {
        $path = isset(self::DOCUMENTS[$document]) ? base_path(self::DOCUMENTS[$document]) : null;
        if ($path === null || ! is_file($path)) {
            return null;
        }

        $html = $this->render(file_get_contents($path), [
            'heading_permalink' => [
                'id_prefix' => '',
                'fragment_prefix' => '',
                'insert' => 'none',
                'apply_id_to_heading' => true,
            ],
        ], [new HeadingPermalinkExtension]);

        return [
            'titles' => $this->titles(),
            'document' => $document,
            'html' => $this->rewriteLinks($html),
        ];
    }

    public function guildNews(): string
    {
        $path = base_path(self::GUILD_NEWS);

        return $this->render(File::isFile($path) ? File::get($path) : '');
    }

    private function render(string $markdown, array $options = [], array $extensions = []): string
    {
        return (string) Str::markdown($markdown, [...self::SAFE_MARKDOWN, ...$options], $extensions);
    }

    /** Point repository-relative links at their served locations and unlink internal source references. */
    private function rewriteLinks(string $html): string
    {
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

        return preg_replace(
            '~<a href="(?:\.\./\.\./app/|docs/developer/)[^"]+">([^<]+)</a>~',
            '$1',
            $html
        );
    }

    /** @return array<string, string> */
    private function titles(): array
    {
        return array_combine(
            array_keys(self::DOCUMENTS),
            array_map(
                static fn (string $file): string => Str::headline(
                    strtolower(pathinfo($file, PATHINFO_FILENAME))
                ),
                array_keys(self::DOCUMENTS)
            )
        );
    }
}
