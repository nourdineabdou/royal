<?php

namespace App\Services;

use App\Models\KitchenRequest;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sorties de stock vers les cuisines (procédure Complex Royal, workflow B), partagées par le site
 * et l'application mobile :
 *   1. la cuisine fait une demande (produits + quantités) ;
 *   2. le magasinier prépare les quantités réelles (elles sont réservées) ;
 *   2b. le responsable des achats approuve les sorties importantes (et peut corriger les quantités) ;
 *   3. le cuisinier valide « je prends » → le stock diminue et un bon de sortie BS est créé.
 *
 * Les droits (permissions) sont vérifiés par les contrôleurs ; ici, les règles métier.
 * Chaque action renvoie le message à afficher.
 */
class KitchenRequestService
{
    /**
     * Demande de la cuisine.
     *
     * @param array{kitchen: string, needed_on?: ?string, notes?: ?string, items: array<int, array{product_id: int, quantity: float}>} $data
     * @return array{0: KitchenRequest, 1: string}
     */
    public function create(array $data, User $user): array
    {
        $kr = DB::transaction(function () use ($data, $user) {
            // Un même produit saisi deux fois est regroupé
            $lines = collect($data['items'])->groupBy('product_id')->map(fn ($rows) => round($rows->sum('quantity'), 2));

            // Demande importante (> seuil % du stock d'un produit, tous magasins) : le responsable des achats
            // l'approuve d'abord, ensuite seulement elle arrive chez le magasinier.
            $inStock = KitchenRequest::stockQuantities(null, $lines->keys());
            $big = $lines->contains(fn ($qty, $pid) => KitchenRequest::exceedsThreshold($qty, $inStock[$pid] ?? 0));

            $kr = KitchenRequest::create([
                'kitchen'      => trim($data['kitchen']),
                'needed_on'    => $data['needed_on'] ?? null,
                'notes'        => $data['notes'] ?? null,
                'requested_by' => $user->id,
                'status'       => $big ? 'to_approve' : 'pending',
            ]);
            foreach ($lines as $pid => $qty) {
                $kr->items()->create(['product_id' => $pid, 'requested_quantity' => $qty]);
            }

            return $kr;
        });

        return [$kr, $kr->status === 'to_approve'
            ? "Demande {$kr->reference} envoyée : quantité importante (plus de " . KitchenRequest::thresholdLabel() . " du stock), le responsable des achats doit l'approuver avant le magasin."
            : "Demande {$kr->reference} envoyée au magasin."];
    }

    /**
     * Le cuisinier prend la marchandise : c'est ici que le stock diminue.
     *
     * @param array<int|string, array<int|string, float|string|null>> $sitesInput item_id => [site_id => quantité]
     */
    public function take(KitchenRequest $kitchenRequest, array $sitesInput, User $user): string
    {
        abort_unless($kitchenRequest->status === 'prepared', 422, $kitchenRequest->status === 'validated'
            ? 'Cette sortie est déjà confirmée.' : 'Cette demande n\'est plus à confirmer.');
        abort_unless($kitchenRequest->canBeTakenBy($user), 403, 'Cette sortie est remise à un autre cuisinier : c\'est lui qui doit la confirmer.');

        $belowMin = [];
        DB::transaction(function () use ($kitchenRequest, $sitesInput, $user, &$belowMin) {
            $kr = KitchenRequest::lockForUpdate()->with(['items.product.unit', 'receiver'])->findOrFail($kitchenRequest->id);
            if ($kr->status !== 'prepared') {
                throw ValidationException::withMessages(['status' => 'Cette demande n\'est plus à confirmer.']);
            }

            // Sites du cuisinier : un seul → tout lui est attribué ; plusieurs → répartition obligatoire.
            $siteIds = $kr->receivingSites($user)->pluck('id')->all();
            $siteErrors = [];

            $bs = 'BS-' . str_pad((string) $kr->id, 5, '0', STR_PAD_LEFT);
            foreach ($kr->items as $item) {
                $qty = (float) $item->delivered_quantity;
                if ($qty <= 0) {
                    continue;
                }

                if (count($siteIds) === 1) {
                    $item->siteAllocations()->create(['site_id' => $siteIds[0], 'quantity' => $qty]);
                } elseif (count($siteIds) > 1) {
                    $split = collect($sitesInput[$item->id] ?? [])
                        ->map(fn ($q) => round((float) $q, 2))
                        ->filter(fn ($q, $sid) => $q > 0 && in_array((int) $sid, $siteIds, true));
                    if (abs($split->sum() - $qty) > 0.01) {
                        $unit = $item->product->unit->symbol ?? '';
                        $siteErrors[] = "{$item->product->name} : reçu " . Qty::format($qty, $unit) . ', réparti ' . Qty::format($split->sum(), $unit);
                        continue;
                    }
                    foreach ($split as $sid => $q) {
                        $item->siteAllocations()->create(['site_id' => (int) $sid, 'quantity' => $q]);
                    }
                }
                $stockItem = StockItem::where('stock_id', $kr->stock_id)->where('product_id', $item->product_id)->lockForUpdate()->first();
                if (!$stockItem || (float) $stockItem->quantity + 0.0001 < $qty) {
                    $unit = $item->product->unit->symbol ?? '';
                    throw ValidationException::withMessages(['stock' =>
                        "Stock insuffisant pour {$item->product->name} : disponible " . Qty::format($stockItem->quantity ?? 0, $unit)
                        . ', remis ' . Qty::format($qty, $unit) . '. Prévenez le magasinier.']);
                }
                $stockItem->decrement('quantity', $qty);

                StockMovement::create([
                    'stock_id'      => $kr->stock_id,
                    'product_id'    => $item->product_id,
                    'type'          => 'out',
                    'quantity'      => $qty,
                    'origin_module' => 'kitchen',
                    'origin_type'   => 'kitchen_request',
                    'origin_id'     => $kr->id,
                    'user_id'       => $user->id,
                    'notes'         => "{$bs} — {$kr->kitchen} — demande {$kr->reference}",
                ]);

                // Seuil minimum atteint dans le Stock Catering ? (la DA automatique sera mise à jour)
                if (app(StockAlertService::class)->isBelow($item->product)) {
                    $belowMin[] = $item->product->name;
                }
            }

            if ($siteErrors) {
                throw ValidationException::withMessages(['sites' => array_merge(
                    ['Répartissez tout ce que vous recevez entre vos sites :'], $siteErrors)]);
            }

            $kr->update([
                'status'       => 'validated',
                'validated_by' => $user->id,
                'validated_at' => now(),
                'bs_number'    => $bs,
            ]);
        });

        $msg = 'Sortie validée : bon de sortie BS-' . str_pad((string) $kitchenRequest->id, 5, '0', STR_PAD_LEFT) . ' créé.';
        if ($belowMin) {
            $msg .= ' Sous le seuil minimum : ' . implode(', ', array_unique($belowMin)) . ' (ajouté à la demande d\'achat automatique du magasinier).';
        }

        return $msg;
    }

    /** Le cuisinier ne prend pas : quantités incorrectes, produit abîmé… la demande revient au magasinier. */
    public function contest(KitchenRequest $kitchenRequest, string $note, User $user): string
    {
        abort_unless($kitchenRequest->status === 'prepared', 422, 'Cette demande n\'est plus à confirmer.');
        abort_unless($kitchenRequest->canBeTakenBy($user), 403, 'Cette sortie est remise à un autre cuisinier.');

        $kitchenRequest->update([
            'status'       => 'pending',
            'contest_note' => 'Cuisine : ' . $note,
            'prepared_by'  => null,
            'prepared_at'  => null,
        ]);

        return "Demande {$kitchenRequest->reference} renvoyée au magasinier.";
    }

    /**
     * Annulation :
     *  - la cuisine annule sa demande tant qu'elle n'est pas préparée ;
     *  - le magasinier annule une demande ou une remise pas encore validée (les quantités réservées sont libérées).
     */
    public function cancel(KitchenRequest $kitchenRequest, User $user): string
    {
        $isStore = $user->can('kitchen.requests.prepare');
        abort_unless(
            $kitchenRequest->requested_by === $user->id || $isStore || $user->hasRole(['admin', 'super-admin']),
            403
        );
        $allowed = $isStore ? ['pending', 'to_approve', 'prepared'] : ['pending'];
        abort_unless(in_array($kitchenRequest->status, $allowed), 422, 'Cette demande ne peut plus être annulée.');
        $kitchenRequest->update(['status' => 'cancelled']);

        return "Demande {$kitchenRequest->reference} annulée.";
    }

    /**
     * Le magasinier initie la sortie (feuille manuscrite, cuisinier au comptoir) : elle part directement « à confirmer ».
     *
     * @param array{kitchen?: ?string, stock_id: int, needed_on?: ?string, notes?: ?string, receiver_id: int, items: array<int, array{product_id: int, quantity: float}>} $data
     * @return array{0: KitchenRequest, 1: string}
     */
    public function createFromStore(array $data, User $user): array
    {
        $kr = DB::transaction(function () use ($data, $user) {
            $stockId = (int) $data['stock_id'];
            $reserved = KitchenRequest::reservedQuantities($stockId);
            $lines = collect($data['items'])->groupBy('product_id')->map(fn ($rows) => round($rows->sum('quantity'), 2));
            $products = Product::with('unit')->whereIn('id', $lines->keys())->get()->keyBy('id');

            $errors = [];
            $big = false;
            foreach ($lines as $pid => $qty) {
                $inStock = (float) StockItem::where('stock_id', $stockId)->where('product_id', $pid)->lockForUpdate()->value('quantity');
                $free = $inStock - ($reserved[$pid] ?? 0);
                if ($qty > $free + 0.0001) {
                    $unit = $products[$pid]->unit->symbol ?? '';
                    $errors[] = "{$products[$pid]->name} : disponible " . Qty::format(max(0, $free), $unit) . ', remis ' . Qty::format($qty, $unit);
                }
                $big = $big || KitchenRequest::exceedsThreshold($qty, $inStock);
            }
            if ($errors) {
                throw ValidationException::withMessages(['items' => array_merge(['Stock insuffisant :'], $errors)]);
            }

            $kr = KitchenRequest::create([
                // Cuisine : celle saisie, sinon la dernière utilisée par ce cuisinier, sinon « Cuisine »
                'kitchen'      => trim((string) ($data['kitchen'] ?? '')) ?: (KitchenRequest::where('requested_by', $data['receiver_id'])->whereNotNull('kitchen')->latest()->value('kitchen') ?: 'Cuisine'),
                'stock_id'     => $stockId,
                'needed_on'    => $data['needed_on'] ?? null,
                'notes'        => $data['notes'] ?? null,
                'requested_by' => $user->id,
                'prepared_by'  => $user->id,
                'prepared_at'  => now(),
                'receiver_id'  => (int) $data['receiver_id'],
                // Sortie importante (> seuil % du stock d'un produit) : le responsable des achats approuve d'abord.
                // Sinon elle part directement au cuisinier, qui confirme la réception.
                'status'       => $big ? 'to_approve' : 'prepared',
            ]);
            foreach ($lines as $pid => $qty) {
                $kr->items()->create(['product_id' => $pid, 'requested_quantity' => $qty, 'delivered_quantity' => $qty]);
            }

            return $kr;
        });

        $kr->load('receiver');

        return [$kr, $kr->status === 'to_approve'
            ? "Sortie {$kr->reference} pour {$kr->receiver->name} : quantité importante (plus de " . KitchenRequest::thresholdLabel() . " du stock), le responsable des achats doit l'approuver, puis le cuisinier la confirme."
            : "Sortie {$kr->reference} remise à {$kr->receiver->name} (« {$kr->kitchen} ») : il doit se connecter et la confirmer pour qu'elle sorte du stock."];
    }

    /**
     * Le magasinier prépare une demande de la cuisine : quantités remises, magasin et cuisinier qui reçoit.
     *
     * @param array{stock_id: int, delivered: array<int|string, float|string|null>, receiver_id: int} $data
     */
    public function prepare(KitchenRequest $kitchenRequest, array $data, User $user): string
    {
        DB::transaction(function () use ($data, $kitchenRequest, $user) {
            $kr = KitchenRequest::lockForUpdate()->with('items.product.unit')->findOrFail($kitchenRequest->id);
            if ($kr->status !== 'pending') {
                throw ValidationException::withMessages(['status' => 'Cette demande a déjà été préparée.']);
            }
            $stockId = (int) $data['stock_id'];
            $reserved = KitchenRequest::reservedQuantities($stockId, $kr->id);
            $errors = [];
            $any = false;
            $big = false;

            foreach ($kr->items as $item) {
                $qty = round((float) ($data['delivered'][$item->id] ?? 0), 2);
                $inStock = (float) StockItem::where('stock_id', $stockId)->where('product_id', $item->product_id)->value('quantity');
                $free = $inStock - ($reserved[$item->product_id] ?? 0);
                if ($qty > $free + 0.0001) {
                    $unit = $item->product->unit->symbol ?? '';
                    $errors[] = "{$item->product->name} : disponible " . Qty::format(max(0, $free), $unit) . ', remis ' . Qty::format($qty, $unit);
                }
                // Au-delà du seuil : approbation nécessaire, sauf si le responsable des achats
                // a déjà approuvé cette quantité sur la demande de la cuisine.
                $alreadyApproved = $kr->approved_at && $qty <= (float) $item->requested_quantity + 0.0001;
                $big = $big || (KitchenRequest::exceedsThreshold($qty, $inStock) && !$alreadyApproved);
                $item->update(['delivered_quantity' => $qty]);
                $any = $any || $qty > 0;
            }

            if ($errors) {
                throw ValidationException::withMessages(['delivered' => array_merge(['Stock insuffisant :'], $errors)]);
            }
            if (!$any) {
                throw ValidationException::withMessages(['delivered' => 'Aucune quantité remise.']);
            }

            $kr->update(array_merge([
                'status'       => $big ? 'to_approve' : 'prepared',
                'stock_id'     => $stockId,
                'prepared_by'  => $user->id,
                'prepared_at'  => now(),
                'receiver_id'  => (int) $data['receiver_id'],
                'contest_note' => null,
            ], $big ? ['approved_by' => null, 'approved_at' => null] : []));
        });

        $status = $kitchenRequest->fresh()->status;

        return $status === 'to_approve'
            ? "Demande {$kitchenRequest->reference} préparée : quantité importante (plus de " . KitchenRequest::thresholdLabel() . " du stock), en attente de l'approbation du responsable des achats."
            : "Demande {$kitchenRequest->reference} remise : en attente de la validation du cuisinier.";
    }

    /**
     * Le responsable des achats approuve (quantités modifiables).
     *
     * @param array<int|string, float|string|null> $qty item_id => quantité (unité de base)
     */
    public function approve(KitchenRequest $kitchenRequest, array $qty, User $user): string
    {
        [$changed, $prepared] = DB::transaction(function () use ($qty, $kitchenRequest, $user) {
            $kr = KitchenRequest::lockForUpdate()->with('items.product.unit')->findOrFail($kitchenRequest->id);
            if ($kr->status !== 'to_approve') {
                throw ValidationException::withMessages(['status' => 'Cette sortie n\'est plus à approuver.']);
            }

            // Avant préparation (demande de la cuisine) : on approuve les quantités demandées, la demande
            // part ensuite au magasinier. Après préparation : on approuve ce qui sort du magasin choisi.
            $prepared = $kr->isPrepared();
            $column = $prepared ? 'delivered_quantity' : 'requested_quantity';
            $reserved = $prepared ? KitchenRequest::reservedQuantities($kr->stock_id, $kr->id) : [];
            $errors = [];
            $any = false;
            $changed = false;

            foreach ($kr->items as $item) {
                $q = round((float) ($qty[$item->id] ?? $item->{$column} ?? 0), 2);
                if ($prepared) {
                    $inStock = (float) StockItem::where('stock_id', $kr->stock_id)->where('product_id', $item->product_id)->lockForUpdate()->value('quantity');
                    $free = $inStock - ($reserved[$item->product_id] ?? 0);
                    if ($q > $free + 0.0001) {
                        $unit = $item->product->unit->symbol ?? '';
                        $errors[] = "{$item->product->name} : disponible " . Qty::format(max(0, $free), $unit) . ', sortie ' . Qty::format($q, $unit);
                    }
                }
                if (abs($q - (float) $item->{$column}) > 0.0001) {
                    $changed = true;
                    $item->update([$column => $q]);
                }
                $any = $any || $q > 0;
            }

            if ($errors) {
                throw ValidationException::withMessages(['qty' => array_merge(['Stock insuffisant :'], $errors)]);
            }
            if (!$any) {
                throw ValidationException::withMessages(['qty' => 'Aucune quantité : utilisez plutôt « Refuser ».']);
            }

            $kr->update([
                'status'      => $prepared ? 'prepared' : 'pending', // → cuisinier / → magasinier
                'approved_by' => $user->id,
                'approved_at' => now(),
            ]);

            return [$changed, $prepared];
        });

        return ($prepared ? 'Sortie ' : 'Demande ') . "{$kitchenRequest->reference} approuvée"
            . ($changed ? ' avec quantités modifiées' : '')
            . ($prepared ? ' : le cuisinier peut la confirmer.' : ' : elle part au magasinier, qui fera la sortie.');
    }

    /**
     * Le responsable des achats refuse :
     *  - une demande de la cuisine (pas encore au magasin) est refusée (annulée) avec le motif ;
     *  - une sortie préparée revient au magasinier avec le motif.
     */
    public function reject(KitchenRequest $kitchenRequest, string $note): string
    {
        abort_unless($kitchenRequest->status === 'to_approve', 422, 'Cette sortie n\'est plus à approuver.');

        if (!$kitchenRequest->isPrepared()) {
            $kitchenRequest->update([
                'status'       => 'cancelled',
                'contest_note' => 'Refusée par le resp. achats : ' . $note,
            ]);

            return "Demande {$kitchenRequest->reference} refusée : le cuisinier verra le motif.";
        }

        $kitchenRequest->update([
            'status'       => 'pending',
            'contest_note' => 'Resp. achats : ' . $note,
            'prepared_by'  => null,
            'prepared_at'  => null,
        ]);

        return "Sortie {$kitchenRequest->reference} renvoyée au magasinier.";
    }

    /**
     * Disponible par magasin pour des produits = stock − déjà remis aux autres cuisines et pas encore validé.
     *
     * @return array<int, array<int, float>> stock_id => [product_id => disponible]
     */
    public function available($stocks, $productIds = null, ?int $exceptRequestId = null): array
    {
        $available = [];
        foreach ($stocks as $s) {
            $reserved = KitchenRequest::reservedQuantities($s->id, $exceptRequestId);
            $qty = StockItem::where('stock_id', $s->id)
                ->when($productIds !== null, fn ($q) => $q->whereIn('product_id', $productIds))
                ->pluck('quantity', 'product_id');
            foreach ($qty as $pid => $q) {
                $available[$s->id][$pid] = max(0, (float) $q - ($reserved[$pid] ?? 0));
            }
            foreach ($productIds ?? [] as $pid) {
                $available[$s->id][$pid] ??= 0.0;
            }
        }

        return $available;
    }
}
