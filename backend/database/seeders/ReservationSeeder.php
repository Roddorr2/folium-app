<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Reservation;
use App\Models\User;
use App\Models\UserNotification;
use App\Models\Work;
use Illuminate\Database\Seeder;

class ReservationSeeder extends Seeder
{
    public function run(): void
    {
        // Work 104 ("La Casa de los Espíritus") has 0 available copies (CASA-C1 is loaned)
        $zeroStockWork = Work::find(104);
        $reader = User::where('email', 'reader@folium.org')->first();
        $limaLibrarian = User::where('email', 'librarian.lima@folium.org')->first();

        if ($zeroStockWork && $reader) {
            Reservation::firstOrCreate(
                [
                    'work_id' => $zeroStockWork->id,
                    'user_id' => $reader->id,
                    'status' => 'pending',
                ],
                [
                    'pickup_branch_id' => 3,
                    'item_id' => null,
                    'created_at' => now()->subDays(2),
                    'updated_at' => now()->subDays(2),
                ]
            );

            UserNotification::firstOrCreate(
                [
                    'user_id' => $reader->id,
                    'type' => 'transfer_lost',
                    'title' => 'Incidencia en Transferencia ILL',
                ],
                [
                    'message' => 'Tu solicitud de préstamo intersede para "La Ciudad y los Perros" (CIU-S1) fue cancelada debido a una incidencia en transporte.',
                    'payload' => ['barcode' => 'CIU-S1'],
                ]
            );
        }

        if ($zeroStockWork && $limaLibrarian) {
            Reservation::firstOrCreate(
                [
                    'work_id' => $zeroStockWork->id,
                    'user_id' => $limaLibrarian->id,
                    'status' => 'pending',
                ],
                [
                    'pickup_branch_id' => 1,
                    'item_id' => null,
                    'created_at' => now()->subDay(),
                    'updated_at' => now()->subDay(),
                ]
            );
        }
    }
}
