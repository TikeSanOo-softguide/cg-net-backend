<?php

namespace App\Http\Controllers\Cms;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\StoreSocialLinkRequest;
use App\Http\Requests\Cms\UpdateSocialLinkRequest;
use App\Models\SocialLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SocialLinkController extends Controller
{
    public function store(StoreSocialLinkRequest $request): RedirectResponse
    {
        $socialLink = SocialLink::query()->create($request->validated());

        activity(ActivityLogName::SocialLink->value)
            ->causedBy($request->user())
            ->performedOn($socialLink)
            ->event(ActivityLogEvent::Created->value)
            ->log('social_link_created');

        return redirect()->route('cms.contacts.index')->with('success', 'cms.contact.social_link_created');
    }

    public function update(UpdateSocialLinkRequest $request, SocialLink $socialLink): RedirectResponse
    {
        $socialLink->update($request->validated());

        activity(ActivityLogName::SocialLink->value)
            ->causedBy($request->user())
            ->performedOn($socialLink)
            ->event(ActivityLogEvent::Updated->value)
            ->log('social_link_updated');

        return redirect()->back()->with('success', 'cms.contact.social_link_updated');
    }

    public function destroy(Request $request, SocialLink $socialLink): RedirectResponse
    {
        $socialLink->delete();

        activity(ActivityLogName::SocialLink->value)
            ->causedBy($request->user())
            ->performedOn($socialLink)
            ->event(ActivityLogEvent::Deleted->value)
            ->log('social_link_deleted');

        return redirect()->route('cms.contacts.index')->with('success', 'cms.contact.social_link_deleted');
    }
}
