<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Seeds ~20 realistic-ish products with varied prices/stock, including a
     * handful with stock = 0 so out-of-stock behavior is easy to exercise.
     */
    public function run(): void
    {
        $products = [
            ['name' => 'Wireless Mouse', 'description' => 'Ergonomic 2.4GHz wireless mouse with adjustable DPI.', 'price' => 19.99, 'stock' => 150, 'sku' => 'ELEC-MOU-001'],
            ['name' => 'Mechanical Keyboard', 'description' => 'RGB backlit mechanical keyboard with blue switches.', 'price' => 59.99, 'stock' => 80, 'sku' => 'ELEC-KEY-002'],
            ['name' => '27" 4K Monitor', 'description' => 'IPS panel 4K UHD monitor with HDR support.', 'price' => 329.00, 'stock' => 25, 'sku' => 'ELEC-MON-003'],
            ['name' => 'USB-C Hub', 'description' => '7-in-1 USB-C hub with HDMI, USB 3.0, and SD card reader.', 'price' => 34.50, 'stock' => 200, 'sku' => 'ELEC-HUB-004'],
            ['name' => 'Noise-Cancelling Headphones', 'description' => 'Over-ear Bluetooth headphones with active noise cancellation.', 'price' => 149.99, 'stock' => 40, 'sku' => 'ELEC-HDP-005'],
            ['name' => 'Webcam 1080p', 'description' => 'Full HD webcam with built-in privacy shutter.', 'price' => 44.99, 'stock' => 0, 'sku' => 'ELEC-CAM-006'],
            ['name' => 'Portable SSD 1TB', 'description' => 'Compact 1TB external SSD, USB 3.2 Gen 2.', 'price' => 89.99, 'stock' => 60, 'sku' => 'ELEC-SSD-007'],
            ['name' => 'Laptop Stand', 'description' => 'Adjustable aluminum laptop stand for desks.', 'price' => 27.95, 'stock' => 120, 'sku' => 'ACC-STA-008'],
            ['name' => 'Wireless Charger Pad', 'description' => '15W fast wireless charging pad, Qi-compatible.', 'price' => 21.99, 'stock' => 0, 'sku' => 'ACC-CHG-009'],
            ['name' => 'Bluetooth Speaker', 'description' => 'Portable waterproof Bluetooth speaker, 12-hour battery.', 'price' => 39.99, 'stock' => 75, 'sku' => 'ELEC-SPK-010'],
            ['name' => 'Office Chair', 'description' => 'Ergonomic mesh-back office chair with lumbar support.', 'price' => 189.00, 'stock' => 15, 'sku' => 'FURN-CHR-011'],
            ['name' => 'Standing Desk', 'description' => 'Electric height-adjustable standing desk.', 'price' => 399.00, 'stock' => 10, 'sku' => 'FURN-DSK-012'],
            ['name' => 'Desk Lamp', 'description' => 'LED desk lamp with adjustable brightness and color temperature.', 'price' => 24.99, 'stock' => 90, 'sku' => 'FURN-LMP-013'],
            ['name' => 'Notebook Set (3-pack)', 'description' => 'A5 hardcover ruled notebooks, pack of three.', 'price' => 14.50, 'stock' => 300, 'sku' => 'STAT-NBK-014'],
            ['name' => 'Gel Pens (12-pack)', 'description' => 'Assorted color gel pens, smooth writing, pack of 12.', 'price' => 8.99, 'stock' => 400, 'sku' => 'STAT-PEN-015'],
            ['name' => 'Backpack', 'description' => 'Water-resistant backpack with padded 15" laptop sleeve.', 'price' => 54.99, 'stock' => 55, 'sku' => 'ACC-BAG-016'],
            ['name' => 'Insulated Water Bottle', 'description' => 'Stainless steel insulated water bottle, 32oz.', 'price' => 22.00, 'stock' => 0, 'sku' => 'ACC-BOT-017'],
            ['name' => 'Smartwatch', 'description' => 'Fitness smartwatch with heart-rate and sleep tracking.', 'price' => 129.99, 'stock' => 35, 'sku' => 'ELEC-WCH-018'],
            ['name' => 'External Hard Drive 4TB', 'description' => 'USB 3.0 external hard drive, 4TB capacity.', 'price' => 99.99, 'stock' => 45, 'sku' => 'ELEC-HDD-019'],
            ['name' => 'Cable Organizer Kit', 'description' => 'Reusable cable ties and clips organizer kit.', 'price' => 9.99, 'stock' => 250, 'sku' => 'ACC-ORG-020'],
        ];

        foreach ($products as $product) {
            Product::updateOrCreate(
                ['sku' => $product['sku']],
                $product
            );
        }
    }
}
