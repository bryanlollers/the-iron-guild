<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentationController extends Controller
{
    public function show(string $document): JsonResponse
    {
        abort_unless(app()->isLocal(), 404);

        $paths = [
            'THE_IRON_GUILD.md' => base_path('docs/THE_IRON_GUILD.md'),
            'LOCAL_DEPLOYMENT.md' => base_path('docs/LOCAL_DEPLOYMENT.md'),
            'README.md' => base_path('README.md'),
            'CHANGELOG.md' => base_path('CHANGELOG.md'),
        ];

        foreach (glob(base_path('docs/*.md')) ?: [] as $path) {
            $paths[basename($path)] ??= $path;
        }

        abort_unless(
            isset($paths[$document]) && is_file($paths[$document]),
            404
        );

        $markdown = file_get_contents($paths[$document]);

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
                'href="../README.md"',
                'href="docs/',
                'src="../resources/images/veyrland-continent.png"',
            ],
            [
                'href="README.md"',
                'href="',
                'src="'.route('docs.world-map', absolute: false).'"',
            ],
            $html,
        );

        $html = preg_replace(
            '~<a href="\.\./(?:app|routes)/[^"]+">([^<]+)</a>~',
            '<code>$1</code>',
            $html
        );

        $titles = array_combine(
            array_keys($paths),
            array_map(
                static fn (string $file): string => match ($file) {
                    'API.md' => 'API',
                    'README.md' => 'Readme',
                    default => Str::headline(
                        strtolower(pathinfo($file, PATHINFO_FILENAME))
                    ),
                },
                array_keys($paths)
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
