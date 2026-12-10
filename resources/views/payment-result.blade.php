<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Paiement {{ $order->reference }}</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #f5f7f6; display: grid; place-items: center; min-height: 100vh; margin: 0; }
        .card { background: #fff; padding: 2rem; border-radius: 12px; max-width: 420px; width: 90%; box-shadow: 0 2px 12px rgba(0,0,0,.08); text-align: center; }
        .paid { color: #1a7f4b; } .pending { color: #9a6b00; } .failed, .canceled { color: #b42318; }
    </style>
</head>
<body>
<div class="card">
    @switch($order->status->value)
        @case('paid')
            <h1 class="paid">Paiement réussi</h1>
            <p>Merci ! Votre commande <strong>{{ $order->reference }}</strong> est payée.</p>
            @break
        @case('pending')
            <h1 class="pending">Paiement en cours</h1>
            <p>Nous attendons la confirmation de l'opérateur. Cette page sera à jour dans quelques instants.</p>
            @break
        @default
            <h1 class="{{ $order->status->value }}">Paiement non abouti</h1>
            <p>Le paiement de la commande <strong>{{ $order->reference }}</strong> n'a pas été validé.</p>
    @endswitch
    <p>Montant : {{ number_format($order->amount, 0, ',', ' ') }} {{ $order->currency }}</p>
</div>
</body>
</html>
