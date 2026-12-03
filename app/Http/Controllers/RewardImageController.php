<?php

namespace App\Http\Controllers;

use App\Services\RewardImages;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RewardImageController extends Controller
{
    public function __invoke(string $image, RewardImages $images): StreamedResponse
    {
        return $images->response($image);
    }
}
