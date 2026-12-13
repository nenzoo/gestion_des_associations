<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\InstitutionalEmailService;
use Illuminate\Http\JsonResponse;

class PublicContactController extends Controller
{
    public function __construct(
        private readonly InstitutionalEmailService $institutionalEmailService,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'contacts' => $this->institutionalEmailService->listPublicOccupiedContacts(),
        ], 200);
    }
}
