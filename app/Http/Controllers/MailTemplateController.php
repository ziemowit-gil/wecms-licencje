<?php

namespace App\Http\Controllers;

use App\Hub\MailTemplates;
use App\Models\Activity;
use App\Models\MailTemplate;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Szablony maili do klientów i gotowy mail dla wybranej witryny. */
class MailTemplateController extends Controller
{
    public function index()
    {
        return view('mail-templates.index', ['templates' => MailTemplate::orderBy('sort')->orderBy('name')->get()]);
    }

    public function create()
    {
        return view('mail-templates.form', ['template' => new MailTemplate(['body' => "Dzień dobry,\n\n\n\nPozdrawiam\n{podpis}"])]);
    }

    public function store(Request $request)
    {
        $template = MailTemplate::create($this->validated($request));
        Activity::log("Dodano szablon maila: {$template->name}.");

        return redirect()->route('mail-templates.index')->with('status', 'Szablon dodany.');
    }

    public function edit(MailTemplate $mailTemplate)
    {
        return view('mail-templates.form', ['template' => $mailTemplate]);
    }

    public function update(Request $request, MailTemplate $mailTemplate)
    {
        $mailTemplate->update($this->validated($request, $mailTemplate));
        Activity::log("Zmieniono szablon maila: {$mailTemplate->name}.");

        return redirect()->route('mail-templates.index')->with('status', 'Zapisano szablon.');
    }

    public function destroy(MailTemplate $mailTemplate)
    {
        $mailTemplate->delete();
        Activity::log("Usunięto szablon maila: {$mailTemplate->name}.");

        return redirect()->route('mail-templates.index')->with('status', 'Szablon usunięty.');
    }

    /** Mail z szablonu uzupełniony danymi witryny, do skopiowania albo otwarcia w programie pocztowym. */
    public function compose(Site $site, MailTemplate $mailTemplate)
    {
        $site->load('customer');

        return view('mail-templates.compose', [
            'site' => $site,
            'template' => $mailTemplate,
            'mail' => MailTemplates::render($mailTemplate, $site),
            'templates' => MailTemplate::orderBy('sort')->orderBy('name')->get(),
        ]);
    }

    private function validated(Request $request, ?MailTemplate $template = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'alpha_dash', 'max:50', Rule::unique('mail_templates')->ignore($template?->id)],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:20000'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
        $data['sort'] = (int) ($data['sort'] ?? 0);

        return $data;
    }
}
