# Laravel + FedaPay : paiement mobile money de bout en bout

![CI](https://github.com/Martin-bourgeois/laravel-fedapay-demo/actions/workflows/ci.yml/badge.svg)

![Exemple de commande payée renvoyée par l’API](docs/screenshots/order-paid.png)

Exemple complet et testé d'intégration de **[FedaPay](https://fedapay.com)** dans une application **Laravel 12**. FedaPay permet de payer par mobile money (MTN, Moov…) et par carte au Bénin et dans la zone UEMOA.

Les tutoriels s'arrêtent souvent au bouton « Payer ». Ce projet traite aussi ce qui casse en production :

| Problème | Solution dans ce projet |
|---|---|
| Le client modifie `?status=approved` dans l'URL de retour | Le statut est **toujours relu auprès de l'API FedaPay** |
| Un faux webhook marque une commande comme payée | **Signature HMAC-SHA256 vérifiée** sur le corps brut, avec une tolérance de temps contre le rejeu |
| FedaPay renvoie le même webhook plusieurs fois | **Idempotence** : chaque événement est enregistré une seule fois (contrainte d'unicité) |
| Un webhook « pending » arrive après « approved » | Une commande payée **ne revient jamais en arrière** |
| FedaPay est momentanément indisponible | Commande conservée, erreur `502` claire, nouvelles tentatives sur erreur réseau |
| Montants en flottants | **Entiers en XOF** (le franc CFA n'a pas de centimes) |

> Projet de démonstration écrit par [Martin Gandigbe](https://linkedin.com/in/martin-gandigbe), développeur full stack et chef de produit d'un portefeuille électronique opéré par FedaPay.

## Parcours de paiement

```
Client ──POST /api/orders──▶ Laravel ──crée la transaction + token──▶ FedaPay
   ◀────── payment_url ──────┘
Client ──paie sur la page FedaPay (mobile money / carte)
FedaPay ──POST /api/webhooks/fedapay (signé)──▶ Laravel : commande « paid »
FedaPay ──redirige vers /payment/callback?id=…──▶ Laravel relit le statut et affiche le résultat
```

## Installation

Prérequis : PHP 8.2+, Composer.

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan db:seed
php artisan serve
```

Le seeder ajoute une commande payée et une commande en attente pour la
démonstration. Ces enregistrements locaux n'effectuent aucun paiement FedaPay.

Renseignez ensuite dans `.env` vos clés **sandbox** FedaPay (compte gratuit sur https://sandbox.fedapay.com) :

```dotenv
FEDAPAY_ENVIRONMENT=sandbox
FEDAPAY_SECRET_KEY=sk_sandbox_...
FEDAPAY_WEBHOOK_SECRET=wh_sandbox_...
```

Pour recevoir les webhooks en local, exposez votre serveur, par exemple avec `ngrok http 8000`. Déclarez ensuite l'URL `https://<votre-tunnel>/api/webhooks/fedapay` dans le tableau de bord FedaPay.

## API

### Créer une commande et obtenir le lien de paiement

```bash
curl -X POST http://localhost:8000/api/orders \
  -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{
    "description": "Sac de maïs 50 kg",
    "amount": 15000,
    "customer_firstname": "Aïcha",
    "customer_lastname": "Dossou",
    "customer_email": "aicha@example.com",
    "customer_phone": "0197000000"
  }'
```

```json
{
  "reference": "CMD-20261124-K7Q2ZP",
  "amount": 15000,
  "currency": "XOF",
  "status": "pending",
  "payment_url": "https://process.fedapay.com/...",
  "paid_at": null
}
```

### Suivre une commande

```bash
curl http://localhost:8000/api/orders/CMD-20261124-K7Q2ZP -H 'Accept: application/json'
```

| Méthode | Route | Rôle |
|---|---|---|
| POST | `/api/orders` | Crée la commande et la transaction FedaPay, renvoie `payment_url` |
| GET | `/api/orders/{reference}` | Statut de la commande |
| POST | `/api/webhooks/fedapay` | Notifications FedaPay (signées) |
| GET | `/payment/callback` | Page de retour après paiement |

Statuts : `pending` · `paid` · `failed` · `canceled` · `refunded`

## Organisation du code

```
app/
├── Enums/OrderStatus.php                     correspondance statuts FedaPay → commande
├── Http/Controllers/
│   ├── OrderController.php                   création de la commande + lien de paiement
│   ├── PaymentCallbackController.php         retour client, statut relu via l'API
│   └── FedaPayWebhookController.php          vérifie, enregistre, met en file, répond 200
├── Jobs/ProcessFedaPayWebhook.php            traitement en arrière-plan, idempotent, 5 tentatives
├── Console/Commands/ListFailedWebhooks.php   php artisan webhooks:failed
├── Models/Order.php, WebhookEvent.php
└── Services/FedaPay/
    ├── FedaPayClient.php                     client HTTP de l'API (sans SDK)
    ├── WebhookEventHandler.php               applique un événement à la commande
    └── WebhookSignature.php                  vérification HMAC + anti-rejeu
```

### Webhooks en file d'attente

FedaPay attend une réponse rapide. Le contrôleur ne fait donc que trois choses : vérifier la signature, enregistrer l'événement une seule fois, et placer un job dans la file. Le traitement se fait ensuite dans `ProcessFedaPayWebhook` :

Chaque événement est traité une seule fois, même si le job est exécuté deux fois : une ligne verrouillée empêche deux traitements simultanés. En cas d'erreur, le job réessaie 5 fois, espacé de 10 s, 1 min, 5 min puis 15 min, et chaque erreur est gardée dans `last_error`. Les échecs restent visibles : `php artisan webhooks:failed` liste les événements qui n'ont jamais abouti, avec leur dernière erreur.

En production, utilisez une file réelle (`QUEUE_CONNECTION=database` ou Redis) et lancez un worker : `php artisan queue:work`. La valeur `sync` de `.env.example` traite les événements immédiatement, pratique pour la démo.

Le client FedaPay utilise directement le client HTTP de Laravel. Il ne dépend d'aucun SDK et chaque appel est facile à simuler dans les tests avec `Http::fake()`.

## Tests

```bash
php artisan test
```

22 tests couvrent : création de la commande (pays du téléphone configurable), validation, indisponibilité de FedaPay, relecture du statut au retour, signature valide ou invalide, rejeu, webhooks en double, événements reçus dans le désordre, mise en file, double exécution du job, enregistrement d'un échec et commande `webhooks:failed`. Aucun appel réel à FedaPay n'est effectué.

## Pistes d'évolution

- Remboursements et paiements sortants (payouts)
- Tâche planifiée qui relance la vérification des commandes restées `pending`

## Licence

MIT
