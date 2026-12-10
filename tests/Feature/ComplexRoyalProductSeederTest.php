<?php

namespace Tests\Feature;

use App\Models\Packaging;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductPackaging;
use App\Models\Unit;
use App\Support\Barcode;
use App\Support\ScanCatalog;
use Database\Seeders\ComplexRoyalProductSeeder;
use Database\Seeders\ProductNameUpdateSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ComplexRoyalProductSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('symbol');
            $table->timestamps();
        });

        Schema::create('product_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });

        Schema::create('packagings', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('reference')->nullable()->unique();
            $table->string('barcode', 64)->nullable()->unique();
            $table->boolean('is_bulk')->default(false);
            $table->boolean('is_consumable')->default(false);
            $table->decimal('sale_price', 10, 2)->nullable();
            $table->foreignId('unit_id')->constrained();
            $table->foreignId('packaging_id')->nullable()->constrained();
            $table->foreignId('product_category_id')->nullable()->constrained();
            $table->timestamps();
        });

        Schema::create('product_packagings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('packaging_id')->constrained();
            $table->decimal('quantity', 10, 2);
            $table->string('barcode', 64)->nullable()->unique();
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('level', 10)->nullable();
            $table->timestamps();
        });

        Schema::create('product_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->string('brand', 100)->nullable();
            $table->string('image')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('stocks', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->decimal('quantity', 10, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('stock_id')->constrained();
            $table->string('type');
            $table->decimal('quantity', 10, 2);
            $table->timestamps();
        });
    }

    public function test_it_adds_catalog_data_and_only_updates_existing_product_names(): void
    {
        $oldUnit = Unit::create(['name' => 'Kilogramme', 'symbol' => 'old']);
        $oldCategory = ProductCategory::create(['name' => 'Ancienne catégorie']);
        $oldPackaging = Packaging::create(['name' => 'Ancien emballage']);
        $oldProduct = Product::create([
            'name' => 'Ancien produit',
            'unit_id' => $oldUnit->id,
            'product_category_id' => $oldCategory->id,
            'packaging_id' => $oldPackaging->id,
        ]);
        $existingCatalogProduct = Product::create([
            'name' => 'Riz cassé personnalisé',
            'reference' => 'CR-001',
            'barcode' => 'LOCAL-CR001',
            'is_bulk' => true,
            'unit_id' => $oldUnit->id,
            'product_category_id' => $oldCategory->id,
            'packaging_id' => $oldPackaging->id,
        ]);
        DB::table('product_packagings')->insert([
            'product_id' => $existingCatalogProduct->id,
            'packaging_id' => $oldPackaging->id,
            'quantity' => 123,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $defaultStockId = DB::table('stocks')->insertGetId([
            'name' => 'Stock par défaut',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('stocks')->insert([
            'name' => 'Autre stock',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('stock_items')->insert([
            'stock_id' => $defaultStockId,
            'product_id' => $oldProduct->id,
            'quantity' => 12,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('stock_movements')->insert([
            'stock_id' => $defaultStockId,
            'product_id' => $oldProduct->id,
            'type' => 'in',
            'quantity' => 12,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(ComplexRoyalProductSeeder::class);
        $packagingCount = ProductPackaging::count();
        $this->seed(ComplexRoyalProductSeeder::class);

        $this->assertSame(96, Product::count());
        $this->assertSame(95, Product::whereNotNull('reference')->count());
        $this->assertSame($packagingCount, ProductPackaging::count());
        $this->assertDatabaseHas('products', ['id' => $oldProduct->id]);
        $this->assertDatabaseHas('packagings', ['id' => $oldPackaging->id]);
        $this->assertDatabaseHas('product_categories', ['id' => $oldCategory->id]);
        $this->assertSame(2, DB::table('stocks')->count());
        $this->assertSame(1, DB::table('stock_items')->count());
        $this->assertSame(1, DB::table('stock_movements')->count());
        $this->assertSame(12.0, (float) DB::table('stock_items')->value('quantity'));
        $this->assertSame(12.0, (float) DB::table('stock_movements')->value('quantity'));

        $existingCatalogProduct->refresh();
        $this->assertSame('Riz cassé', $existingCatalogProduct->name);
        $this->assertSame('LOCAL-CR001', $existingCatalogProduct->barcode);
        $this->assertTrue($existingCatalogProduct->is_bulk);
        $this->assertSame($oldUnit->id, $existingCatalogProduct->unit_id);
        $this->assertSame($oldCategory->id, $existingCatalogProduct->product_category_id);
        $this->assertSame($oldPackaging->id, $existingCatalogProduct->packaging_id);
        $this->assertSame(123.0, (float) ProductPackaging::where('product_id', $existingCatalogProduct->id)
            ->where('packaging_id', $oldPackaging->id)
            ->value('quantity'));

        $forks = Product::where('reference', 'CR-095')->firstOrFail();
        $this->assertSame('pcs', $forks->unit->symbol);
        $this->assertSame('Paquet de 50 pièces', $forks->packaging->name);
        $this->assertSame(50.0, (float) ProductPackaging::where('product_id', $forks->id)
            ->where('packaging_id', $forks->packaging_id)
            ->value('quantity'));
        $this->assertSame(1.0, (float) ProductPackaging::where('product_id', $forks->id)
            ->whereHas('packaging', fn ($query) => $query->where('name', 'Pièce'))
            ->value('quantity'));

        $this->assertSame('8410300342465', Product::where('reference', 'CR-042')->value('barcode'));
        $this->assertSame('6111251460476', ProductPackaging::whereHas('product', fn ($query) => $query->where('reference', 'CR-005'))
            ->where('quantity', 6000)
            ->value('barcode'));
    }

    public function test_it_renames_legacy_catalog_names_without_creating_duplicates_or_changing_stock(): void
    {
        $unit = Unit::create(['name' => 'Gramme', 'symbol' => 'g']);
        $product = Product::create([
            'name' => 'Quaker',
            'unit_id' => $unit->id,
        ]);
        $stockId = DB::table('stocks')->insertGetId([
            'name' => 'Stock de test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('stock_items')->insert([
            'stock_id' => $stockId,
            'product_id' => $product->id,
            'quantity' => 8,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->seed(ComplexRoyalProductSeeder::class);
        $this->seed(ComplexRoyalProductSeeder::class);

        $product->refresh();
        $this->assertSame('Quaker boite', $product->name);
        $this->assertSame(95, Product::count());
        $this->assertSame(8.0, (float) DB::table('stock_items')
            ->where('stock_id', $stockId)
            ->where('product_id', $product->id)
            ->value('quantity'));
    }

    public function test_it_only_resolves_packaging_barcodes_not_base_unit_barcodes(): void
    {
        $unit = Unit::create(['name' => 'Gramme', 'symbol' => 'g']);
        $packaging = Packaging::create(['name' => 'Sac']);
        $product = Product::create([
            'name' => 'Farine de test',
            'unit_id' => $unit->id,
            'barcode' => 'BASE-001',
        ]);
        $productPackaging = ProductPackaging::create([
            'product_id' => $product->id,
            'packaging_id' => $packaging->id,
            'quantity' => 1000,
            'barcode' => 'PACK-001',
        ]);

        $this->assertNull(Barcode::resolve('BASE-001'));
        $this->assertSame($productPackaging->id, Barcode::resolve('PACK-001')['packaging']->id);
        $this->assertArrayNotHasKey('barcode', ScanCatalog::entry($product));
    }

    public function test_name_update_seeder_only_renames_existing_products(): void
    {
        $unit = Unit::create(['name' => 'Gramme', 'symbol' => 'g']);
        $product = Product::create([
            'name' => 'Quaker',
            'unit_id' => $unit->id,
        ]);
        $initialProductCount = Product::count();

        $this->seed(ProductNameUpdateSeeder::class);

        $product->refresh();
        $this->assertSame('Quaker boite', $product->name);
        $this->assertSame($initialProductCount, Product::count());
        $this->assertDatabaseMissing('products', ['reference' => 'CR-002']);
        $this->assertSame(1, Unit::count());
        $this->assertSame(0, ProductCategory::count());
        $this->assertSame(0, Packaging::count());
    }
}
