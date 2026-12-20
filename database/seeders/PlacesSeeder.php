<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Place;
use Illuminate\Database\Seeder;

class PlacesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Category::firstOrCreate(['slug' => 'station'], ['name' => 'Bike Station']);
        Category::firstOrCreate(['slug' => 'workshop'], ['name' => 'Bike Workshop']);
        Category::firstOrCreate(['slug' => 'store'], ['name' => 'Bike Store']);
        Category::firstOrCreate(['slug' => 'restroom'], ['name' => 'Restroom']);

        $stationCategoryId = Category::where('slug', 'station')->value('id');
        $workshopCategoryId = Category::where('slug', 'workshop')->value('id');
        $storeCategoryId = Category::where('slug', 'store')->value('id');
        $restroomCategoryId = Category::where('slug', 'restroom')->value('id');

        // Not matched by coordinates: the column rounds them to 7 decimals
        Place::firstOrCreate(['name' => 'Madero', 'category_id' => $stationCategoryId], [
            'description' => 'Frente Catedra, fuera de Dary Queen',
            'capacity' => 5,
            'latitude' => 21.881591781750803,
            'longitude' => -102.29581174258954,
        ]);

        Place::firstOrCreate(['name' => 'El Yersi', 'category_id' => $workshopCategoryId], [
            'description' => 'Agencia de bicis a mitad de la calle Union',
            'schedule' => '10:00 - 21:00',
            'latitude' => 21.86811807210745,
            'longitude' => -102.24274646043305,
        ]);

        Place::firstOrCreate(['name' => 'Abel Bicicletas y Partes', 'category_id' => $storeCategoryId], [
            'description' => 'Atras del mercado juarez (mercado de la birria)',
            'schedule' => '09:00 - 19:00',
            'latitude' => 21.883401224747434,
            'longitude' => -102.29917991907547,
        ]);

        Place::firstOrCreate(['name' => 'El Parian (planta alta)', 'category_id' => $restroomCategoryId], [
            'description' => 'Baño Público en el tercer piso del centro comercial',
            'schedule' => '10:00 - 22:00',
            'cost' => 8.0,
            'latitude' => 21.882963481669155,
            'longitude' => -102.295815118261,
        ]);
    }
}
