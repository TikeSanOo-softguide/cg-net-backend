<?php

namespace App\Http\Controllers\Cms;

use App\Enums\ActivityLogEvent;
use App\Enums\ActivityLogName;
use App\Enums\SocialLinkPlatform;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\StoreContactRequest;
use App\Http\Requests\Cms\UpdateContactRequest;
use App\Models\Contact;
use App\Models\SocialLink;
use App\Support\CmsBulkDelete;
use App\Support\CmsListing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function index(Request $request): Response
    {
        $listing = CmsListing::paginate(
            $request,
            Contact::query(),
            ['contact_point'],
            ['created_at', 'updated_at'],
        );

        return Inertia::render('Cms/contact/Index', [
            'items' => $listing['paginator']->through(fn(Contact $item) => $this->payload($item)),
            'filters' => $listing['filters'],
            'socialLinks' => SocialLink::query()
                ->orderBy('platform')
                ->orderBy('id')
                ->get(['id', 'platform', 'url', 'is_active', 'created_at', 'updated_at']),
            'socialLinkPlatforms' => SocialLinkPlatform::values(),
        ]);
    }

    public function create(): RedirectResponse
    {
        return redirect()->route('cms.contacts.index');
    }

    public function store(StoreContactRequest $request): RedirectResponse
    {
        $contact = Contact::query()->create($request->validated());

        activity(ActivityLogName::Contact->value)->causedBy($request->user())->performedOn($contact)->event(ActivityLogEvent::Created->value)->log('contact_created');

        return redirect()->route('cms.contacts.index')->with('success', 'cms.contact.created');
    }

    public function edit(Contact $contact): RedirectResponse
    {
        return redirect()->route('cms.contacts.index');
    }

    public function update(UpdateContactRequest $request, Contact $contact): RedirectResponse
    {
        $contact = Contact::findOrFail($contact->id);
        $contact->update($request->validated());

        activity(ActivityLogName::Contact->value)->causedBy($request->user())->performedOn($contact)->event(ActivityLogEvent::Updated->value)->log('contact_updated');

        return redirect()->back()->with('success', 'cms.contact.updated');
    }

    public function destroy(Request $request, Contact $contact): RedirectResponse
    {
        $contact->delete();

        activity(ActivityLogName::Contact->value)->causedBy($request->user())->performedOn($contact)->event(ActivityLogEvent::Deleted->value)->log('contact_deleted');

        return redirect()->route('cms.contacts.index')->with('success', 'cms.contact.deleted');
    }

    public function bulkDestroy(Request $request): RedirectResponse
    {
        return CmsBulkDelete::run(
            $request,
            Contact::query(),
            'cms.contacts.index',
            'contact_deleted',
            ActivityLogName::Contact,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'contact_point' => $contact->contact_point,
            'created_at' => $contact->created_at?->toIso8601String(),
            'updated_at' => $contact->updated_at?->toIso8601String(),
        ];
    }
}
