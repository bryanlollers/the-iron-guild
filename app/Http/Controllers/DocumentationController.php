<?php

namespace App\Http\Controllers;

use App\Actions\Documentation\PlayerDocuments;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentationController extends Controller
{
    public function show(PlayerDocuments $documents, string $document): JsonResponse
    {
        abort_unless(app()->isLocal(), 404);

        $page = $documents->show($document);
        abort_if($page === null, 404);

        return response()->json($page);
    }

    public function worldMap(): BinaryFileResponse
    {
        abort_unless(app()->isLocal(), 404);

        return response()->file(resource_path('images/veyrland-continent.png'));
    }
}
