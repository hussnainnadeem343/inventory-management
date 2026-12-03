<?php

namespace Tests\Feature;

use App\Exports\ProductsExport;
use App\Exports\ProductsSampleExport;
use App\Models\Brand;
use App\Models\Category;
use App\Models\InventoryItem;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class ProductImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_download_sample_csv_template(): void
    {
        $shop = Shop::create(['name' => 'Import Store', 'code' => 'IMP-01', 'status' => 'active']);
        $admin = User::factory()->create(['shop_id' => $shop->id, 'role' => 'shop_admin', 'status' => 'active']);

        $response = $this->actingAs($admin)->get('/products/template');
        $response->assertOk();
        $response->assertHeader('Content-Disposition', 'attachment; filename="products_sample_template.csv"');
    }

    public function test_can_bulk_import_products_via_csv_and_auto_create_brands_and_categories(): void
    {
        $shop = Shop::create(['name' => 'Bulk Import Store', 'code' => 'BIS-01', 'status' => 'active']);
        $admin = User::factory()->create(['shop_id' => $shop->id, 'role' => 'shop_admin', 'status' => 'active']);

        $csvContent = implode("\n", [
            'Item Name,SKU,Brand,Category,Pack Size,Unit,Purchase Price,Selling Price,Opening Stock,Alert Quantity,Expiry Date',
            'Matte Lipstick Plum,LIP-PLUM-01,Brand Novel,Makeup,1 pc,PCS,120,250,50,5,2027-10-10',
            'Hydrating Serum 30ml,SER-HYD-30,Brand Glow,Skincare,30 ml,BOTTLE,350,600,20,4,2028-01-01',
        ]);

        $file = UploadedFile::fake()->createWithContent('products.csv', $csvContent);

        $response = $this->actingAs($admin)->post('/products/import', [
            'file' => $file,
        ]);

        $response->assertRedirect('/products/import');
        $response->assertSessionHas('success');

        // 1. Verify products created
        $this->assertDatabaseHas('inventory_items', [
            'shop_id' => $shop->id,
            'item_name' => 'Matte Lipstick Plum',
            'sku' => 'LIP-PLUM-01',
            'quantity' => 50,
            'purchase_price' => 120,
            'selling_price' => 250,
        ]);

        $this->assertDatabaseHas('inventory_items', [
            'shop_id' => $shop->id,
            'item_name' => 'Hydrating Serum 30ml',
            'sku' => 'SER-HYD-30',
            'quantity' => 20,
            'purchase_price' => 350,
            'selling_price' => 600,
        ]);

        // 2. Verify Brands and Categories auto-created
        $this->assertDatabaseHas('brands', ['shop_id' => $shop->id, 'name' => 'Brand Novel']);
        $this->assertDatabaseHas('brands', ['shop_id' => $shop->id, 'name' => 'Brand Glow']);
        $this->assertDatabaseHas('categories', ['shop_id' => $shop->id, 'name' => 'Makeup']);
        $this->assertDatabaseHas('categories', ['shop_id' => $shop->id, 'name' => 'Skincare']);

        // 3. Verify batches created for opening stock
        $this->assertDatabaseHas('product_batches', [
            'shop_id' => $shop->id,
            'batch_no' => 'BATCH-001',
            'quantity' => 50,
        ]);
        $this->assertDatabaseHas('product_batches', [
            'shop_id' => $shop->id,
            'batch_no' => 'BATCH-001',
            'quantity' => 20,
        ]);
    }

    public function test_sample_download_adapts_columns_to_lube_and_retail_business_types(): void
    {
        $lubeShop = Shop::create([
            'name' => 'Apex Lube Pit',
            'code' => 'LUBE-EXP-01',
            'business_type' => 'Lube (Oil Changing) Station',
            'status' => 'active',
        ]);
        $lubeAdmin = User::factory()->create(['shop_id' => $lubeShop->id, 'role' => 'shop_admin', 'status' => 'active']);

        // 1. Lube XLSX sample download
        $lubeXlsx = $this->actingAs($lubeAdmin)->get('/products/template?format=xlsx');
        $lubeXlsx->assertOk();
        $this->assertStringContainsString('products_sample_lube.xlsx', (string) $lubeXlsx->headers->get('content-disposition'));

        // Verify Lube schema headings & sample rows
        $lubeSample = new ProductsSampleExport(true);
        $this->assertContains('Product Classification', $lubeSample->headings());
        $this->assertContains('Oil Sub-Type', $lubeSample->headings());
        $this->assertContains('Volume (Liters)', $lubeSample->headings());
        $this->assertContains('Purchase Price', $lubeSample->headings());
        $this->assertContains('Selling Price', $lubeSample->headings());

        // 2. Retail XLSX sample download
        $retailShop = Shop::create([
            'name' => 'City Mart',
            'code' => 'RET-EXP-01',
            'business_type' => 'Retail & General Business',
            'status' => 'active',
        ]);
        $retailAdmin = User::factory()->create(['shop_id' => $retailShop->id, 'role' => 'shop_admin', 'status' => 'active']);

        $retailXlsx = $this->actingAs($retailAdmin)->get('/products/template?format=xlsx');
        $retailXlsx->assertOk();
        $this->assertStringContainsString('products_sample_retail.xlsx', (string) $retailXlsx->headers->get('content-disposition'));

        $retailSample = new ProductsSampleExport(false);
        $this->assertNotContains('Product Classification', $retailSample->headings());
        $this->assertNotContains('Oil Sub-Type', $retailSample->headings());
        $this->assertContains('Purchase Price', $retailSample->headings());
        $this->assertContains('Selling Price', $retailSample->headings());
    }

    public function test_lube_business_can_import_lube_columns_and_export_excel_with_purchase_and_selling_amounts(): void
    {
        $lubeShop = Shop::create([
            'name' => 'Lube Master',
            'code' => 'LUBE-IMP-01',
            'business_type' => 'Lube (Oil Changing) Station',
            'status' => 'active',
        ]);
        $admin = User::factory()->create(['shop_id' => $lubeShop->id, 'role' => 'shop_admin', 'status' => 'active']);

        $csvContent = implode("\n", [
            'Item Name,SKU,Brand,Category,Product Classification,Oil Sub-Type,Volume (Liters),Measure Unit,Pack Size,Low Stock Alert Quantity,Expiry Date,Purchase Price,Selling Price,Opening Stock,Status',
            'Shell Helix 4L,SH-4L-01,Shell,Engine Oils,oil,packaged,4,CAN,4,5,2028-05-01,4000,4800,10,active',
            'Caltex Delo Loose,CAL-LOOSE-01,Caltex,Loose Oils,oil,loose,1,LTR,1,50,,900,1150,100,active',
            'Mobil Rimula 208L Drum,MOB-208,Mobil,Bulk Drums,oil,drum,208,DRUM,208,1,,180000,205000,2,active',
            'Cabin Air Filter,CAF-01,Denso,Filters,general,,,PCS,1,8,,450,750,20,active',
        ]);

        $file = UploadedFile::fake()->createWithContent('lube_products.csv', $csvContent);
        $this->actingAs($admin)->post('/products/import', ['file' => $file])->assertRedirect('/products/import');

        $this->assertDatabaseHas('inventory_items', [
            'shop_id' => $lubeShop->id,
            'sku' => 'SH-4L-01',
            'product_type' => 'standard',
            'is_loose' => 0,
            'liters' => 4,
            'unit' => 'CAN',
            'purchase_price' => 4000,
            'selling_price' => 4800,
            'quantity' => 10,
        ]);

        $this->assertDatabaseHas('inventory_items', [
            'shop_id' => $lubeShop->id,
            'sku' => 'CAL-LOOSE-01',
            'product_type' => 'loose',
            'is_loose' => 1,
            'liters' => 1,
            'unit' => 'LTR',
        ]);

        $this->assertDatabaseHas('inventory_items', [
            'shop_id' => $lubeShop->id,
            'sku' => 'MOB-208',
            'product_type' => 'drum',
            'is_loose' => 0,
            'liters' => 208,
            'unit' => 'DRUM',
        ]);

        $this->assertDatabaseHas('inventory_items', [
            'shop_id' => $lubeShop->id,
            'sku' => 'CAF-01',
            'product_type' => 'standard',
            'is_loose' => 0,
            'unit' => 'PCS',
        ]);

        // Verify /products screen shows Export Excel & Add Product, and no longer shows Sample Excel / Import buttons in toolbar
        $this->actingAs($admin)->get('/products')
            ->assertOk()
            ->assertSee('Export Excel')
            ->assertSee('+ Add Product')
            ->assertDontSee('Sample Excel')
            ->assertDontSee('<i class="bi bi-upload me-1"></i>Import Bulk Product', false)
            ->assertSee('Auto Lube Catalog Mode');

        // Verify /products/export downloads .xlsx with business-specific filename & includes purchase/selling amounts
        $exportRes = $this->actingAs($admin)->get('/products/export');
        $exportRes->assertOk();
        $this->assertStringContainsString('products-lube-', (string) $exportRes->headers->get('content-disposition'));
        $this->assertStringContainsString('.xlsx', (string) $exportRes->headers->get('content-disposition'));

        // Verify mapped row values for Purchase Amount (10 * 4000 = 40000) and Selling Amount (10 * 4800 = 48000)
        $shellItem = InventoryItem::where('sku', 'SH-4L-01')->firstOrFail();
        $productsExport = new ProductsExport(InventoryItem::query(), true);
        $this->assertContains('Purchase Price (Rs.)', $productsExport->headings());
        $this->assertContains('Selling Price (Rs.)', $productsExport->headings());
        $this->assertContains('Purchase Amount (Rs.)', $productsExport->headings());
        $this->assertContains('Selling Amount (Rs.)', $productsExport->headings());
        $this->assertContains('Oil Sub-Type', $productsExport->headings());

        $mappedRow = $productsExport->map($shellItem);
        $this->assertContains(4000.0, $mappedRow);
        $this->assertContains(4800.0, $mappedRow);
        $this->assertContains(40000.0, $mappedRow);
        $this->assertContains(48000.0, $mappedRow);
    }

    public function test_can_import_lube_xlsx_sample_file_and_bom_prefixed_csv_without_header_errors(): void
    {
        $lubeShop = Shop::create([
            'name' => 'Lube XLSX Test',
            'code' => 'LUBE-XLSX-01',
            'business_type' => 'Lube (Oil Changing) Station',
            'status' => 'active',
        ]);
        $admin = User::factory()->create(['shop_id' => $lubeShop->id, 'role' => 'shop_admin', 'status' => 'active']);

        // 1. Real .xlsx upload generated directly from ProductsSampleExport
        $xlsxBinary = Excel::raw(new ProductsSampleExport(true), \Maatwebsite\Excel\Excel::XLSX);
        $xlsxFile = UploadedFile::fake()->createWithContent('products_sample_lube.xlsx', $xlsxBinary);

        $xlsxResponse = $this->actingAs($admin)->post('/products/import', [
            'file' => $xlsxFile,
        ]);
        $xlsxResponse->assertRedirect('/products/import');
        $xlsxResponse->assertSessionHas('success');

        $this->assertDatabaseHas('inventory_items', [
            'shop_id' => $lubeShop->id,
            'sku' => 'SH-HX7-4L',
            'item_name' => 'Shell Helix HX7 10W-40 4L',
            'purchase_price' => 4200,
            'selling_price' => 4950,
        ]);

        // 2. CSV upload with UTF-8 BOM matching the exact user payload (using a second shop)
        $lubeShop2 = Shop::create([
            'name' => 'Lube CSV BOM Test',
            'code' => 'LUBE-BOM-01',
            'business_type' => 'Lube (Oil Changing) Station',
            'status' => 'active',
        ]);
        $admin2 = User::factory()->create(['shop_id' => $lubeShop2->id, 'role' => 'shop_admin', 'status' => 'active']);

        $csvWithBom = "\xEF\xBB\xBF" . implode("\n", [
            'Item Name,SKU,Brand,Category,Product Classification,Oil Sub-Type,Volume (Liters),Measure Unit,Pack Size,Low Stock Alert Quantity,Expiry Date,Purchase Price,Selling Price,Opening Stock,Status',
            'Shell Helix HX7 10W-40 4L,SH-HX7-4L,Shell,Engine Oils,oil,packaged,4,CAN,4,5,2028-12-03,4200,4950,12,active',
            'Caltex Delo Gold 15W-40 (Loose),CAL-DELO-L,Caltex,Loose Oils,oil,loose,1,LTR,1,50,,950,1200,200,active',
            'Shell Rimula R4 15W-40 208L Drum,SH-R4-208,Shell,Bulk Drums,oil,drum,208,DRUM,208,1,,185000,210000,2,active',
            'Toyota Genuine Oil Filter,TOY-OF-01,Toyota,Oil Filters,general,,,PCS,1,10,,650,950,25,active',
        ]);

        $csvFile = UploadedFile::fake()->createWithContent('products_lube.csv', $csvWithBom);
        $csvResponse = $this->actingAs($admin2)->post('/products/import', [
            'file' => $csvFile,
        ]);
        $csvResponse->assertRedirect('/products/import');
        $csvResponse->assertSessionHas('success');
        $this->assertDatabaseCount('inventory_items', 8); // 4 from xlsx + 4 from bom csv
    }

    public function test_import_bulk_product_screen_renders_for_lube_and_retail_businesses(): void
    {
        $lubeShop = Shop::create([
            'name' => 'Lube Import UI',
            'code' => 'LUBE-UI-01',
            'business_type' => 'Lube (Oil Changing) Station',
            'status' => 'active',
        ]);
        $lubeAdmin = User::factory()->create(['shop_id' => $lubeShop->id, 'role' => 'shop_admin', 'status' => 'active']);

        $this->actingAs($lubeAdmin)->get('/products/import')
            ->assertOk()
            ->assertSee('Import Bulk Product')
            ->assertSee('Auto Lube &amp; Oil Station Format', false)
            ->assertDontSee('Expected Columns &amp; Sample Preview', false);

        $retailShop = Shop::create([
            'name' => 'Retail Import UI',
            'code' => 'RET-UI-01',
            'business_type' => 'Retail & General Business',
            'status' => 'active',
        ]);
        $retailAdmin = User::factory()->create(['shop_id' => $retailShop->id, 'role' => 'shop_admin', 'status' => 'active']);

        $this->actingAs($retailAdmin)->get('/products/import')
            ->assertOk()
            ->assertSee('Import Bulk Product')
            ->assertSee('Standard Retail Format')
            ->assertDontSee('Expected Columns &amp; Sample Preview', false);

        // Staff without products.import permission is denied
        $staff = User::factory()->create(['shop_id' => $retailShop->id, 'role' => 'staff', 'status' => 'active']);
        $this->actingAs($staff)->get('/products/import')->assertForbidden();
    }

    public function test_duplicate_product_with_same_name_brand_and_category_is_skipped_on_import(): void
    {
        $shop = Shop::create([
            'name' => 'Dup Check Store',
            'code' => 'DUP-01',
            'business_type' => 'Lube (Oil Changing) Station',
            'status' => 'active',
        ]);
        $admin = User::factory()->create(['shop_id' => $shop->id, 'role' => 'shop_admin', 'status' => 'active']);

        $brand = Brand::create(['shop_id' => $shop->id, 'name' => 'Shell', 'status' => 'active', 'created_by' => $admin->id]);
        $category = Category::create(['shop_id' => $shop->id, 'name' => 'Engine Oils', 'status' => 'active', 'created_by' => $admin->id]);

        InventoryItem::create([
            'shop_id' => $shop->id,
            'item_name' => 'Shell Helix HX7 4L',
            'sku' => 'EXISTING-SKU-01',
            'brand_id' => $brand->id,
            'category_id' => $category->id,
            'unit' => 'CAN',
            'status' => 'active',
            'created_by' => $admin->id,
        ]);

        // Row 1: Same Item Name + Brand + Category (even with different SKU and case) -> skipped!
        // Row 2: Same Item Name + DIFFERENT Brand -> imported!
        $csvContent = implode("\n", [
            'Item Name,SKU,Brand,Category,Product Classification,Oil Sub-Type,Volume (Liters),Measure Unit,Pack Size,Low Stock Alert Quantity,Expiry Date,Purchase Price,Selling Price,Opening Stock,Status',
            'shell helix hx7 4l,NEW-SKU-99,Shell,Engine Oils,oil,packaged,4,CAN,4,5,,4200,4950,10,active',
            'Shell Helix HX7 4L,NEW-SKU-100,Caltex,Engine Oils,oil,packaged,4,CAN,4,5,,4100,4850,5,active',
        ]);

        $file = UploadedFile::fake()->createWithContent('dup_check.csv', $csvContent);
        $response = $this->actingAs($admin)->followingRedirects()->post('/products/import', ['file' => $file]);

        $response->assertOk()
            ->assertSee('Import Bulk Product')
            ->assertSee('Failed Record')
            ->assertSee('shell helix hx7 4l')
            ->assertSee('NEW-SKU-99')
            ->assertSee('Product with the same Brand and Category already exists.');

        $this->assertDatabaseCount('inventory_items', 2);
        $this->assertDatabaseMissing('inventory_items', ['sku' => 'NEW-SKU-99']);
        $this->assertDatabaseHas('inventory_items', ['sku' => 'NEW-SKU-100']);
    }
}
