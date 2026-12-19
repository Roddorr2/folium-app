<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Item;
use App\Models\Transfer;
use App\Models\User;
use Illuminate\Database\Seeder;

class TransferSeeder extends Seeder
{
    public function run(): void
    {
        $reader = User::where('email', 'reader@folium.org')->first();
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->first();
        $networkLibrarian = User::where('email', 'network.librarian@folium.org')->first();
        $admin = User::where('email', 'admin@folium.org')->first();

        $seeds = [
            // 1. Repatriación en tránsito: Lima (1) -> Cusco (3) — Flora Huayaquilensis
            [
                'barcode' => 'HUAY-C1',
                'origin_branch_id' => 1,
                'destination_branch_id' => 3,
                'user_id' => $reader?->id,
                'requested_by_user_id' => $limaLibrarian?->id,
                'reported_by_user_id' => null,
                'status' => 'in_transit',
                'reason' => 'repatriation',
                'resolved_at' => null,
                'item_status' => 'in_transit',
                'item_current_branch_id' => 1,
            ],
            // 2. Solicitud ILL en tránsito: Arequipa (2) -> Lima (1) — El Origen de las Especies
            [
                'barcode' => 'DAR-S1',
                'origin_branch_id' => 2,
                'destination_branch_id' => 1,
                'user_id' => $reader?->id,
                'requested_by_user_id' => $reader?->id,
                'reported_by_user_id' => null,
                'status' => 'in_transit',
                'reason' => 'ill_request',
                'resolved_at' => null,
                'item_status' => 'in_transit',
                'item_current_branch_id' => 2,
            ],
            // 3. Solicitud ILL en tránsito: Trujillo (4) -> Cusco (3) — Cosmos
            [
                'barcode' => 'COS-T1',
                'origin_branch_id' => 4,
                'destination_branch_id' => 3,
                'user_id' => $reader?->id,
                'requested_by_user_id' => $networkLibrarian?->id,
                'reported_by_user_id' => null,
                'status' => 'in_transit',
                'reason' => 'Solicitado para seminario de astronomía en Sede Cusco',
                'resolved_at' => null,
                'item_status' => 'in_transit',
                'item_current_branch_id' => 4,
            ],
            // 4. Transferencia pendiente de despacho: Arequipa (2) -> Trujillo (4) — El Laberinto de la Soledad
            [
                'barcode' => 'LAB-S1',
                'origin_branch_id' => 2,
                'destination_branch_id' => 4,
                'user_id' => $reader?->id,
                'requested_by_user_id' => $reader?->id,
                'reported_by_user_id' => null,
                'status' => 'pending',
                'reason' => 'ill_request',
                'resolved_at' => null,
                'item_status' => 'in_transit',
                'item_current_branch_id' => 2,
            ],
            // 5. Transferencia histórica completada: Lima (1) -> Trujillo (4) — Ficciones
            [
                'barcode' => 'FIC-T1',
                'origin_branch_id' => 1,
                'destination_branch_id' => 4,
                'user_id' => $reader?->id,
                'requested_by_user_id' => $reader?->id,
                'reported_by_user_id' => null,
                'status' => 'completed',
                'reason' => 'ill_request',
                'resolved_at' => now()->subDays(4),
                'item_status' => 'available',
                'item_current_branch_id' => 4,
            ],
            // 6. Incidencia de extravío en tránsito (RF5.6): Arequipa (2) -> Cusco (3) — La Ciudad y los Perros
            [
                'barcode' => 'CIU-S1',
                'origin_branch_id' => 2,
                'destination_branch_id' => 3,
                'user_id' => $reader?->id,
                'requested_by_user_id' => $reader?->id,
                'reported_by_user_id' => ($networkLibrarian ?? $admin)?->id,
                'status' => 'failed',
                'reason' => 'Valija intersede sin registro de arribo tras 15 días en transporte.',
                'resolved_at' => now()->subDays(2),
                'item_status' => 'lost',
                'item_current_branch_id' => 2,
            ],
        ];

        foreach ($seeds as $seed) {
            $item = Item::where('barcode', $seed['barcode'])->first();
            if (! $item) {
                continue;
            }

            Transfer::firstOrCreate(
                [
                    'item_id' => $item->id,
                    'origin_branch_id' => $seed['origin_branch_id'],
                    'destination_branch_id' => $seed['destination_branch_id'],
                    'status' => $seed['status'],
                ],
                [
                    'user_id' => $seed['user_id'],
                    'requested_by_user_id' => $seed['requested_by_user_id'],
                    'reported_by_user_id' => $seed['reported_by_user_id'],
                    'reason' => $seed['reason'],
                    'resolved_at' => $seed['resolved_at'],
                ]
            );

            $item->update([
                'status' => $seed['item_status'],
                'current_branch_id' => $seed['item_current_branch_id'],
            ]);
        }
    }
}
