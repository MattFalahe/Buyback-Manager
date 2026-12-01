<?php

namespace BuybackManager\Http\Controllers;

use BuybackManager\Http\Controllers\Traits\ScopesCorporationAccess;
use BuybackManager\Models\BuybackLocationRule;
use BuybackManager\Models\BuybackSetting;
use BuybackManager\Services\LocationResolver;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Seat\Web\Http\Controllers\Controller;

/**
 * Admin CRUD for a corp's buyback location allow-list, plus the SDE name
 * search, the structures of a system and the corporation search behind the
 * location picker. Scoped like the other Settings pages.
 */
class LocationController extends Controller
{
    use ScopesCorporationAccess;

    protected LocationResolver $resolver;

    public function __construct(LocationResolver $resolver)
    {
        $this->resolver = $resolver;
    }

    public function index(Request $request, int $settingId)
    {
        $setting = $this->authorizedSetting($request, $settingId, ['corporation', 'targetCorporation']);
        $rules = $setting->locationRules()
            ->orderBy('location_type')
            ->orderBy('location_name')
            ->orderBy('owner_name')
            ->get();

        return view('buyback-manager::settings.locations', [
            'setting' => $setting,
            'rules' => $rules,
            'owners' => $this->ownerChoices($setting),
            'listedStructureIds' => $rules->where('location_type', BuybackLocationRule::TYPE_STRUCTURE)
                ->pluck('location_id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all(),
        ]);
    }

    public function store(Request $request, int $settingId)
    {
        $setting = $this->authorizedSetting($request, $settingId);

        $validated = $request->validate([
            'location_type' => 'required|in:' . implode(',', BuybackLocationRule::ALL_TYPES),
            'location_id' => 'exclude_if:location_type,' . BuybackLocationRule::TYPE_ANYWHERE . '|required|integer|min:1',
            'location_name' => 'nullable|string|max:255',
            'owner_corporation_id' => 'nullable|integer|min:0',
            'haul_fee_per_m3' => 'nullable|numeric|min:0|max:1000000',
        ]);

        $type = $validated['location_type'];
        $anywhere = $type === BuybackLocationRule::TYPE_ANYWHERE;
        $locationId = $anywhere ? 0 : (int) $validated['location_id'];

        // A station or structure is one place already, so an owner there
        // could only ever agree or turn the rule into one that never matches.
        $ownerId = in_array($type, BuybackLocationRule::OWNER_TYPES, true)
            ? (int) ($validated['owner_corporation_id'] ?? 0)
            : 0;

        if ($anywhere && $ownerId === 0) {
            throw ValidationException::withMessages([
                'owner_corporation_id' => 'Anywhere needs an owner. A programme with no location rules already takes contracts anywhere.',
            ]);
        }

        // Resolve a fresh name from the SDE rather than trusting the posted
        // one; fall back to the posted name, then nothing.
        $name = $anywhere ? null : ($this->resolver->nameFor($type, $locationId) ?: ($validated['location_name'] ?? null));

        $fee = (float) ($validated['haul_fee_per_m3'] ?? 0);

        // Adding a location again sets its fee, as the fee form on each row does.
        $rule = BuybackLocationRule::updateOrCreate(
            [
                'setting_id' => $setting->id,
                'location_type' => $type,
                'location_id' => $locationId,
                'owner_corporation_id' => $ownerId,
            ],
            [
                'location_name' => $name,
                'owner_name' => $ownerId > 0 ? $this->resolver->corporationName($ownerId) : null,
                'haul_fee_per_m3' => $fee > 0 ? $fee : null,
            ]
        );

        return redirect()->route('buyback-manager.settings.locations.index', $setting->id)
            ->with('success', $rule->wasRecentlyCreated ? 'Location added.' : 'Location saved.');
    }

    /**
     * Several structures picked from one system, a rule each, all with the
     * same fee.
     */
    public function storeStructures(Request $request, int $settingId)
    {
        $setting = $this->authorizedSetting($request, $settingId);

        $validated = $request->validate([
            'structure_ids' => 'required|array|min:1|max:200',
            'structure_ids.*' => 'integer|min:1',
            'haul_fee_per_m3' => 'nullable|numeric|min:0|max:1000000',
        ]);

        $fee = (float) ($validated['haul_fee_per_m3'] ?? 0);
        $structureIds = array_values(array_unique(array_map('intval', $validated['structure_ids'])));
        $added = 0;

        foreach ($structureIds as $structureId) {
            $rule = BuybackLocationRule::updateOrCreate(
                [
                    'setting_id' => $setting->id,
                    'location_type' => BuybackLocationRule::TYPE_STRUCTURE,
                    'location_id' => $structureId,
                    'owner_corporation_id' => 0,
                ],
                [
                    'location_name' => $this->resolver->nameFor(BuybackLocationRule::TYPE_STRUCTURE, $structureId),
                    'haul_fee_per_m3' => $fee > 0 ? $fee : null,
                ]
            );
            $added += $rule->wasRecentlyCreated ? 1 : 0;
        }

        $saved = count($structureIds) - $added;
        $message = [];
        if ($added > 0) {
            $message[] = $added . ($added === 1 ? ' structure added.' : ' structures added.');
        }
        if ($saved > 0) {
            $message[] = $saved . ' already on the list, fee saved.';
        }

        return redirect()->route('buyback-manager.settings.locations.index', $setting->id)
            ->with('success', implode(' ', $message));
    }

    public function destroy(Request $request, int $settingId, int $ruleId)
    {
        $this->authorizedSetting($request, $settingId);

        $rule = BuybackLocationRule::where('setting_id', $settingId)
            ->where('id', $ruleId)
            ->firstOrFail();
        $rule->delete();

        return redirect()->route('buyback-manager.settings.locations.index', $settingId)
            ->with('success', 'Location removed.');
    }

    /**
     * AJAX name search for the location picker. Returns JSON
     * [{id, name}, ...] for the requested type.
     */
    public function search(Request $request)
    {
        $request->validate([
            'type' => 'required|in:' . implode(',', BuybackLocationRule::ALL_TYPES),
            'q' => 'required|string|max:100',
        ]);

        return response()->json(
            $this->resolver->search($request->input('type'), (string) $request->input('q'))
        );
    }

    /**
     * AJAX: the structures SeAT knows in one system, with their owners.
     */
    public function structures(Request $request)
    {
        $request->validate(['system_id' => 'required|integer|min:1']);

        return response()->json($this->resolver->structuresInSystem((int) $request->input('system_id')));
    }

    /**
     * AJAX: corporations by name or ticker, for an owner's rule.
     */
    public function corporations(Request $request)
    {
        $request->validate(['q' => 'required|string|max:100']);

        return response()->json($this->resolver->searchCorporations((string) $request->input('q')));
    }

    /**
     * The owners offered without a search: the programme's own corporation,
     * and the corporation contracts go to when that is another one.
     *
     * @return array<int, string>
     */
    private function ownerChoices(BuybackSetting $setting): array
    {
        $own = (int) $setting->corporation_id;
        $choices = [$own => 'Ours (' . (optional($setting->corporation)->name ?? ('corporation #' . $own)) . ')'];

        $target = (int) $setting->target_corporation_id;
        if ($setting->target_type === BuybackSetting::TARGET_CORP && $target > 0 && $target !== $own) {
            $choices[$target] = 'Contract target (' . (optional($setting->targetCorporation)->name
                ?: ($setting->target_corporation_name ?: ('corporation #' . $target))) . ')';
        }

        return $choices;
    }
}
