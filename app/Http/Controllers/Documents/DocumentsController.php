<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Http\Requests\DocumentContentRequest;
use App\Models\Asset;
use App\Models\Document;
use App\Models\DocumentTemplate;
use App\Models\User;
use App\Services\Documents\DocumentPrintService;
use App\Services\Documents\DocumentService;
use App\Services\Documents\SignatureService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DocumentsController extends Controller
{
    public function __construct(
        private DocumentService $documents,
        private SignatureService $signatures,
    ) {
        $this->middleware('auth');
    }

    public function index(Request $request): View
    {
        $this->authorize('view', Document::class);

        $query = Document::with(['assignedTo', 'templateVersion', 'items', 'signatures']);
        if ($search = trim((string) $request->input('search', ''))) {
            $query->where(function ($query) use ($search) {
                $query->where('number', 'like', '%'.$search.'%')
                    ->orWhereHas('assignedTo', fn ($users) => $users->where('first_name', 'like', '%'.$search.'%')
                        ->orWhere('last_name', 'like', '%'.$search.'%'));
            });
        }
        $totals = (clone $query)->setEagerLoads([])->select('status')->selectRaw('count(*) as total')->groupBy('status')->pluck('total', 'status');
        if ($request->input('status') === 'open') {
            $query->whereIn('status', Document::OPEN_STATUSES);
        } elseif (in_array($request->input('status'), Document::STATUSES, true)) {
            $query->where('status', $request->input('status'));
        }

        return view('documents.index')->with('counts', [
            'all' => $totals->sum(),
            'needs_signature' => $totals->only(Document::OPEN_STATUSES)->sum(),
            'signed' => $totals->get(Document::STATUS_SIGNED, 0),
            'cancelled' => $totals->get(Document::STATUS_CANCELLED, 0),
        ])->with('documents', $query->orderByDesc('id')->paginate(25)->withQueryString());
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Document::class);
        $user = $request->filled('assigned_to_id') ? User::findOrFail($request->integer('assigned_to_id')) : null;
        if ($user) {
            app(DocumentPrintService::class)->authorizeUser($user);
        }

        return view('documents.create')
            ->with('user', $user)
            ->with('assetId', $user && $request->filled('asset_id') ? $request->integer('asset_id') : null)
            ->with('templates', DocumentTemplate::active()
                ->whereHas('currentVersion')
                ->with('currentVersion')
                ->orderBy('name')
                ->get());
    }

    /**
     * What the person holds, and whether they already signed for it, to pick from on the create page.
     */
    public function assignedAssets(User $user): JsonResponse
    {
        $this->authorize('create', Document::class);
        app(DocumentPrintService::class)->authorizeUser($user);
        // One over the limit of a document, so the page knows that the list is cut.
        $assets = $user->assets()->with('model')->limit(101)->get()->filter(fn (Asset $asset) => Gate::allows('view', $asset));

        return response()->json($assets->values()->map(fn (Asset $asset) => [
            'id' => $asset->id,
            'asset_tag' => $asset->asset_tag,
            'name' => $asset->name,
            'model' => $asset->model?->name,
            'serial' => $asset->serial,
            'signed_on' => $this->documents->signedFor($user, $asset)?->number,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Document::class);

        $validated = $request->validate([
            'document_template_id' => ['required', 'integer', 'exists:document_templates,id'],
            'assigned_to_id' => ['required', 'integer', 'exists:users,id'],
            'asset_source' => ['nullable', 'in:all,selected'],
            'asset_ids' => ['exclude_if:asset_source,all', 'required', 'array', 'min:1'],
            'asset_ids.*' => ['exclude_if:asset_source,all', 'integer', 'exists:assets,id'],
            'assigned_asset_ids' => ['exclude_unless:asset_source,all', 'required_with:pick_assets', 'array', 'min:1'],
            'assigned_asset_ids.*' => ['integer'],
            'notes' => ['nullable', 'string', 'max:65535'],
        ]);

        $template = DocumentTemplate::with('currentVersion')->findOrFail($validated['document_template_id']);
        if (! $template->active) {
            return redirect()->back()->withInput()->with('error', trans('documents.general.template_unavailable'));
        }
        $version = $template->currentVersion;

        if (! $version) {
            return redirect()->back()->withInput()->with('error', trans('documents.general.no_published_version'));
        }

        $assignee = User::findOrFail($validated['assigned_to_id']);
        app(DocumentPrintService::class)->authorizeUser($assignee);
        $assets = $request->input('asset_source') === 'all'
            ? $assignee->assets()->when($validated['assigned_asset_ids'] ?? null, fn ($query, $ids) => $query->whereIn('assets.id', $ids))->limit(101)->get()
            : Asset::whereIn('id', $validated['asset_ids'])->get();
        if ($assets->isEmpty() || $assets->count() > 100) {
            return redirect()->back()->withInput()->with('error', trans($assets->isEmpty() ? 'documents.general.no_print_assets' : 'documents.general.print_asset_limit'));
        }
        foreach ($assets as $asset) {
            $this->authorize('view', $asset);
        }

        try {
            $document = $this->documents->generate($version, $assignee, $assets, ['notes' => $validated['notes'] ?? null], $request->user());
        } catch (\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('documents.show', $document)
            ->with('success', trans('documents.general.created'));
    }

    public function show(Document $document): View
    {
        $this->authorize('view', $document);

        $document->load(['assignedTo', 'templateVersion.template', 'items', 'signatures', 'replacedBy']);

        $logs = \App\Models\Actionlog::where('item_type', Document::class)
            ->where('item_id', $document->id)
            ->with('adminuser')
            ->orderByDesc('created_at')
            ->get();

        return view('documents.show')
            ->with('document', $document)
            ->with('progress', $document->signatureProgress())
            ->with('logs', $logs);
    }

    public function printView(Document $document): View
    {
        $this->authorize('download', $document);
        $document->load(['templateVersion', 'items', 'signatures']);
        $editable = $this->documents->isEditable($document) && auth()->user()->can('update', $document);
        if ($editable) {
            // Shown only: the time is stored when someone prints.
            $document->data = [...$document->data, 'document.time' => $this->documents->printTime($document)];
        }

        return view('documents.print', [
            'document' => $document,
            'isPreview' => false,
            'editable' => $editable,
        ]);
    }

    /**
     * The browser is about to print: the stored PDF gets the same time.
     */
    public function printTime(Document $document): JsonResponse
    {
        $this->authorize('update', $document);

        return response()->json(['time' => $this->documents->stampPrintTime($document)->data['document.time'] ?? '']);
    }

    /**
     * Stream the stored (immutable) PDF (spec §10).
     */
    public function pdf(Request $request, Document $document): BinaryFileResponse
    {
        $this->authorize('download', $document);

        if (! $document->pdf_path || ! Storage::exists($document->pdf_path)) {
            abort(404, trans('documents.general.pdf_missing'));
        }

        if ($request->user()->can('update', $document)) {
            $document = $this->documents->stampPrintTime($document);
        }
        $this->documents->logDownloaded($document, $request->user());

        if ($request->boolean('inline')) {
            return response()->file(Storage::path($document->pdf_path), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$document->number.'.pdf"',
            ]);
        }

        return response()->download(Storage::path($document->pdf_path), $document->number.'.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * Record a signature (digital capture or printed wet-ink).
     */
    public function sign(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('sign', $document);

        $validated = $request->validate([
            'role' => ['required', 'string', 'max:30'],
            'method' => ['required', 'in:digital,printed'],
            'asset_ids' => ['required_with:pick_assets', 'array', 'min:1'],
            'asset_ids.*' => ['integer'],
            'signature' => ['required_if:method,digital', 'nullable', 'string'],
            'agree_terms' => $document->templateVersion?->eula_enabled && $request->input('method') === 'digital'
                ? ['accepted'] : ['nullable', 'boolean'],
        ]);

        $role = $validated['role'];
        $progress = $document->signatureProgress();

        if (! in_array($role, $progress['required'])) {
            return redirect()->back()->with('error', trans('documents.general.unknown_role'));
        }

        if (in_array($role, $progress['obtained'])) {
            return redirect()->back()->with('error', trans('documents.general.already_signed'));
        }

        try {
            if ($validated['method'] === 'digital') {
                $this->signatures->storeDigital($document, $role, $request->user(), (string) $validated['signature'], $request);
            } else {
                $this->signatures->recordPrinted($document, $role, $request->user(), $request);
            }
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('documents.show', $document)
            ->with('success', trans('documents.general.signature_captured'));
    }

    public function fields(DocumentContentRequest $request, Document $document): RedirectResponse
    {
        try {
            $this->documents->updateContent($document, $request->validated(), $request->user());
        } catch (\RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route($request->boolean('from_preview') ? 'documents.web-print' : 'documents.show', $document)->with('success', trans('documents.general.fields_saved'));
    }

    public function markPending(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('update', $document);

        try {
            $this->documents->markPendingSignature($document, $request->user());
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('documents.show', $document)
            ->with('success', trans('documents.general.mark_pending_success'));
    }

    public function cancel(Request $request, Document $document): RedirectResponse
    {
        $this->authorize('cancel', $document);

        $validated = $request->validate([
            'cancel_reason' => ['required', 'string', 'max:191'],
        ]);

        try {
            $this->documents->cancel($document, $request->user(), $validated['cancel_reason']);
        } catch (\RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->route('documents.show', $document)
            ->with('success', trans('documents.general.cancel_success'));
    }
}
