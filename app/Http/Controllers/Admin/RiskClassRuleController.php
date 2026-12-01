<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RiskClassRuleRequest;
use App\Models\StageHazard;
use App\Services\Haccp\RiskClassifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Reference data: the S×L bands that classify product stage hazards (CCP / OPRP / PRP / none), edited
 * as one set.
 */
class RiskClassRuleController extends Controller
{
    public function index(RiskClassifier $classifier): View
    {
        return view('admin.reference.risk-classes.index', [
            'rules' => $classifier->rules(),
            'options' => $classifier->options(),
            'ratedHazards' => StageHazard::query()->whereNotNull('severity')->whereNotNull('likelihood')->count(),
        ]);
    }

    public function update(RiskClassRuleRequest $request, RiskClassifier $classifier): RedirectResponse
    {
        $reclassify = $request->boolean('reclassify');
        $result = $classifier->replaceRules($request->bands(), $reclassify);

        $message = $reclassify
            ? __('reference.risk_classes.saved_reclassified', ['count' => $result['reclassified'], 'cards' => $result['cards']])
            : __('reference.risk_classes.saved');

        return redirect()->route('admin.reference.risk-classes.index')->with('status', $message);
    }
}
