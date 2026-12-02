<?php

declare(strict_types=1);

use App\Database\Seeds\ProductCatalogSeeder;
use App\Models\CategoryModel;
use App\Models\ProductModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;

final class CatalogPagesTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';

    public function testDeclaredPagesAndUnknownUrl(): void
    {
        foreach ([
            '/' => 'Temukan barang yang pas untukmu.',
            '/katalog' => 'Katalog',
            '/about' => 'Tentang ShopEase',
            '/contact' => 'Kontak',
        ] as $path => $heading) {
            $page = $this->get($path);
            $page->assertOK();
            $page->assertSee($heading, 'h1');
        }

        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionCode(404);
        $this->get('/halaman-tidak-terdaftar');
    }

    public function testAutoRoutingIsDisabled(): void
    {
        $this->expectException(PageNotFoundException::class);
        $this->expectExceptionCode(404);
        $this->get('/HomeController/index');
    }

    public function testCategoryLinksMatchCatalogSections(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        $home = $this->parse($this->get('/')->getBody());
        $catalog = $this->parse($this->get('/katalog')->getBody());

        foreach (['elektronik', 'fashion', 'aksesori'] as $slug) {
            $this->assertGreaterThan(
                0,
                $home->query('//a[contains(@href, "/katalog#' . $slug . '")]')->length,
                'Beranda harus menautkan ke /katalog#' . $slug
            );
            $this->assertSame(
                1,
                $catalog->query('//section[@id="' . $slug . '"]')->length,
                'Katalog harus memiliki section#' . $slug
            );
        }
    }

    public function testLatestProductsMatchCatalogAndSeederCanRunTwice(): void
    {
        $this->seed(ProductCatalogSeeder::class);
        $home = $this->parse($this->get('/')->getBody());
        $catalog = $this->parse($this->get('/katalog')->getBody());

        $latest = $this->readCards($home, '//section[@aria-labelledby="latest-title"]');
        $all = $this->readCards($catalog, '//main');

        $this->assertSame(['headphone-studio', 'tote-kanvas', 'jam-tempo'], array_keys($latest));
        $this->assertSame(0, $home->query('//section[@aria-labelledby="bestsellers-title"]')->length);
        $this->seed(ProductCatalogSeeder::class);
        $this->assertSame(7, model(ProductModel::class)->countAllResults());
        $this->assertCount(7, $all);
        foreach ($latest as $id => $label) {
            $this->assertSame($label, $all[$id]);
        }
    }

    public function testEqualRankUsesNameAndMissingFileGetsLocalPlaceholder(): void
    {
        $category = model(CategoryModel::class)->insert(['name' => 'Gawai', 'slug' => 'gawai']);
        $base = ['id_category' => $category, 'price' => 1500, 'stock' => 0, 'status' => ProductModel::AVAILABLE];
        $products = model(ProductModel::class);
        $z = $products->insert(['slug' => 'z', 'name' => 'Zeta'] + $base);
        $a = $products->insert(['slug' => 'a', 'name' => 'Alfa'] + $base);
        $this->db->table('products')->whereIn('id_product', [$z, $a])->update(['created_at' => '2026-11-29 00:00:00']);
        $this->db->table('product_images')->insert([
            'id_product' => $z,
            'filename' => 'tidak-ada.png',
            'demo_frame' => 'top-left',
            'is_primary' => 1,
        ]);

        $response = $this->get('/');
        $page = $this->parse($response->getBody());
        $this->assertSame(['a', 'z'], array_keys($this->readCards($page, '//section[@aria-labelledby="latest-title"]')));
        $this->assertSame(2, $page->query('//article//img[contains(@src, "/placeholder.svg")]')->length);
        $response->assertSee('Habis');
        $products->update($a, ['status' => ProductModel::UNAVAILABLE]);
        $this->get('/katalog')->assertDontSee('Alfa');
        $this->get('/')->assertDontSee('Alfa');
    }

    public function testEmptyGroupsAndCategoriesKeepNavigation(): void
    {
        model(CategoryModel::class)->insert(['name' => 'Gawai', 'slug' => 'gawai']);
        $this->get('/')->assertSee('Belum ada produk terbaru.');
        $this->get('/katalog')->assertSee('Belum ada produk dalam kategori ini.');

        $this->db->table('categories')->emptyTable();
        $this->get('/')->assertSee('Belum ada kategori yang tersedia.');
        $emptyCatalog = $this->get('/katalog');
        $emptyCatalog->assertSee('Belum ada kategori di katalog.');
        $emptyCatalog->assertSeeLink('Beranda');
    }

    private function parse(string $html): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return new DOMXPath($document);
    }

    private function readCards(DOMXPath $page, string $scope): array
    {
        $cards = [];
        foreach ($page->query($scope . '//article[@data-product]') as $article) {
            $cards[$article->getAttribute('data-product')] = [
                $page->evaluate('normalize-space(.//h3)', $article),
                $page->evaluate('normalize-space(.//p[@class="product-price"])', $article),
            ];
        }

        return $cards;
    }
}
