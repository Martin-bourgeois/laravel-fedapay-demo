<?php

namespace App\Contracts;

use App\Models\Order;

/**
 * Passerelle de paiement : ce que l'application demande à un fournisseur. Les contrôleurs
 * dépendent de cette interface, pas d'un fournisseur précis (principe d'inversion des dépendances).
 */
interface PaymentGateway
{
    /**
     * Crée la transaction chez le fournisseur et renvoie ses données (id, status…).
     *
     * @return array<string, mixed>
     */
    public function createTransaction(Order $order, string $callbackUrl): array;

    /**
     * Génère le lien de paiement hébergé par le fournisseur.
     *
     * @return array{token: string, url: string}
     */
    public function generateToken(int|string $transactionId): array;

    /**
     * Relit la transaction chez le fournisseur : source de vérité pour le statut.
     *
     * @return array<string, mixed>
     */
    public function retrieveTransaction(int|string $transactionId): array;
}
