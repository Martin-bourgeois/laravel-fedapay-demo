<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\FedaPay\FedaPayClient;
use App\Services\FedaPay\FedaPayException;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Page de retour après paiement. FedaPay y redirige le client avec ?id=…&status=….
 * On ne fait jamais confiance au statut présent dans l'URL : il est relu auprès de FedaPay.
 */
class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request, FedaPayClient $fedapay): View
    {
        $transactionId = (string) $request->query('id', '');
        $order = $transactionId !== ''
            ? Order::where('fedapay_transaction_id', $transactionId)->first()
            : null;

        if (! $order) {
            abort(404, 'Paiement introuvable');
        }

        try {
            $transaction = $fedapay->retrieveTransaction($transactionId);
            $order->applyFedaPayStatus((string) ($transaction['status'] ?? 'pending'));
        } catch (FedaPayException) {
            // Le webhook mettra la commande à jour : on affiche le dernier statut connu
        }

        return view('payment-result', ['order' => $order->fresh()]);
    }
}
