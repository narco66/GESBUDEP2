<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Commitment;
use App\Models\Currency;
use App\Models\Exercise;
use App\Models\Liquidation;
use App\Models\Need;
use App\Models\Payment;
use App\Models\PaymentOrder;
use App\Services\Expenditure\NeedService;
use App\Services\Security\OrganizationScopeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ExpenditureController extends Controller
{
    public function __construct(
        private readonly OrganizationScopeService $orgScope,
        private readonly NeedService $needService,
    ) {}

    public function needs(Request $request): JsonResponse
    {
        $this->authorize('needs.view');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        $query = Need::query()
            ->where('exercise_id', $exercise->id)
            ->with(['organizationUnit:id,code,short_label', 'requester:id,display_name'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at');

        $this->orgScope->scopeNeeds($query);

        $needs = $query->paginate(min((int) $request->query('per_page', 20), 100));

        return response()->json($needs);
    }

    public function storeNeed(Request $request): JsonResponse
    {
        $this->authorize('needs.create');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        $data = $request->validate([
            'subject' => 'required|string|max:500',
            'need_type' => 'required|in:goods,services,works,training',
            'priority' => 'required|in:low,medium,high,critical',
            'organization_unit_id' => 'required|uuid|exists:organization_units,id',
            'budget_line_id' => 'required|uuid|exists:budget_lines,id',
            'justification' => 'nullable|string|max:2000',
            'lines' => 'required|array|min:1',
            'lines.*.description' => 'required|string|max:500',
            'lines.*.item_type' => 'required|in:goods,services,works,training',
            'lines.*.quantity' => 'required|numeric|min:0.01',
            'lines.*.unit_price' => 'required|numeric|min:0',
        ]);

        $allowedUnits = $this->orgScope->organizationUnitIdsFor($request->user());
        if ($allowedUnits !== null && ! in_array($data['organization_unit_id'], $allowedUnits, true)) {
            throw ValidationException::withMessages([
                'organization_unit_id' => 'Structure hors de votre périmètre organisationnel.',
            ]);
        }

        foreach ($data['lines'] as &$line) {
            $line['estimated_amount'] = (float) $line['quantity'] * (float) $line['unit_price'];
        }

        $xaf = Currency::query()->where('code', 'XAF')->firstOrFail();

        $need = $this->needService->create([
            'exercise_id' => $exercise->id,
            'reference' => $this->needService->generateReference($exercise->fiscal_year),
            'subject' => $data['subject'],
            'need_type' => $data['need_type'],
            'priority' => $data['priority'],
            'organization_unit_id' => $data['organization_unit_id'],
            'budget_line_id' => $data['budget_line_id'],
            'justification' => $data['justification'] ?? null,
            'currency_id' => $xaf->id,
            'lines' => $data['lines'],
        ], $request->user()->id);

        return response()->json(['data' => $need->load('lines')], 201);
    }

    public function need(string $id): JsonResponse
    {
        $this->authorize('needs.view');

        $query = Need::query()
            ->with(['lines', 'organizationUnit', 'budgetLine:id,code,label', 'requester:id,display_name']);

        $this->orgScope->scopeNeeds($query);

        $need = $query->findOrFail($id);

        return response()->json(['data' => $need]);
    }

    public function commitments(Request $request): JsonResponse
    {
        $this->authorize('commitments.view');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        $commitments = Commitment::query()
            ->where('exercise_id', $exercise->id)
            ->with(['thirdParty:id,code,legal_name', 'need:id,reference'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at')
            ->paginate(min((int) $request->query('per_page', 20), 100));

        return response()->json($commitments);
    }

    public function commitment(string $id): JsonResponse
    {
        $this->authorize('commitments.view');

        $commitment = Commitment::query()
            ->with(['lines.budgetLine', 'thirdParty', 'need'])
            ->findOrFail($id);

        return response()->json(['data' => $commitment]);
    }

    public function payments(Request $request): JsonResponse
    {
        $this->authorize('payments.view');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        $payments = Payment::query()
            ->where('exercise_id', $exercise->id)
            ->with(['paymentOrder:id,reference', 'bankAccount:id,bank_name,iban_or_account'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('payment_date')
            ->paginate(min((int) $request->query('per_page', 20), 100));

        return response()->json($payments);
    }

    public function liquidations(Request $request): JsonResponse
    {
        $this->authorize('liquidations.view');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        $liquidations = Liquidation::query()
            ->where('exercise_id', $exercise->id)
            ->with(['commitment:id,reference', 'commitment.thirdParty:id,legal_name'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at')
            ->paginate(min((int) $request->query('per_page', 20), 100));

        return response()->json($liquidations);
    }

    public function paymentOrders(Request $request): JsonResponse
    {
        $this->authorize('payment_orders.view');

        $exercise = $request->attributes->get('current_exercise') ?? Exercise::current();
        if (! $exercise) {
            return response()->json(['message' => 'Exercice requis.'], 422);
        }

        $orders = PaymentOrder::query()
            ->where('exercise_id', $exercise->id)
            ->with(['liquidation:id,reference'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderByDesc('created_at')
            ->paginate(min((int) $request->query('per_page', 20), 100));

        return response()->json($orders);
    }
}
