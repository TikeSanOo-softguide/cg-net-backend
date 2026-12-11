<?php

namespace App\Http\Controllers\Api\Contact;

use App\Http\Controllers\Controller;
use App\Http\Resources\Contact\SocialLinkResource;
use App\Models\SocialLink;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SocialLinkController extends Controller
{
    public function show(): AnonymousResourceCollection
    {
        return SocialLinkResource::collection(
            SocialLink::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->get(),
        );
    }
}
