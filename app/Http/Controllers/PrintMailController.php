<?php

namespace App\Http\Controllers;

use App\Services\MailingAddressBook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Print-ready TTM envelopes and Avery 5160 label sheets (Knuckleball Pro).
 */
class PrintMailController extends Controller
{
    public const array FORMATS = ['envelopes', 'sase', 'labels', 'return-labels'];

    public const int LABELS_PER_SHEET = 30;

    public function __invoke(Request $request, string $format, MailingAddressBook $addressBook): View|RedirectResponse
    {
        $user = $request->user();
        $request->validate(['players' => ['nullable', 'string', 'max:1000']]);

        $needsReturnAddress = in_array($format, ['envelopes', 'sase', 'return-labels'], true);

        if ($needsReturnAddress && ! $user->hasReturnAddress()) {
            return redirect()->route('print.index')->with('flash.banner', 'Add your return address before printing envelopes.');
        }

        $recipients = $format === 'return-labels'
            ? collect()
            : $addressBook->forPlayers($user, explode(',', (string) $request->query('players', '')));

        if ($format !== 'return-labels' && $recipients->isEmpty()) {
            return redirect()->route('print.index')->with('flash.banner', 'Choose at least one player with a known address.');
        }

        return view('print.mail', [
            'format' => $format,
            'recipients' => $recipients,
            'returnLines' => $user->returnAddressLines(),
            'labels' => match ($format) {
                'labels' => $recipients->pluck('lines')->all(),
                'return-labels' => array_fill(0, self::LABELS_PER_SHEET, $user->returnAddressLines()),
                default => [],
            },
        ]);
    }
}
