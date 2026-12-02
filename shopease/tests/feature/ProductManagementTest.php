<?php

declare(strict_types=1);

use App\Models\CategoryModel;
use App\Models\ProductImageModel;
use App\Models\ProductModel;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\I18n\Time;
use CodeIgniter\Security\Exceptions\SecurityException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;

final class ProductManagementTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $namespace = 'App';

    public function testAdminAndOperatorHaveAccessWhileCustomerAndGuestDoNot(): void
    {
        $this->get('/admin/categories')->assertRedirectTo('/login');
        $this->get('/admin/products/new')->assertRedirectTo('/login');
        $this->get('/admin/products/photos/1')->assertRedirectTo('/login');
        $this->submit('/admin/products')->assertRedirectTo('/login');

        $this->signIn('customer');
        $this->get('/admin/products')->assertStatus(403);
        $this->get('/admin/categories/new')->assertStatus(403);
        $this->get('/admin/products/photos/1')->assertStatus(403);
        $this->submit('/admin/products/1/photos/1/primary')->assertStatus(403);
        $this->submit('/admin/categories/1/delete')->assertStatus(403);

        foreach (['admin', 'operator'] as $role) {
            $this->signIn($role);
            $this->get('/' . $role)->assertSeeLink('Kelola produk');
            $this->get('/admin/products')->assertOK();
            $this->get('/admin/categories')->assertOK();
        }
    }

    public function testCategoryAndProductLifecycleWithValidationAndPublicInventory(): void
    {
        $this->signIn('operator');
        $this->submit('/admin/categories', ['name' => 'Audio Pro'])->assertRedirectTo('/admin/categories');
        $category = model(CategoryModel::class)->where('slug', 'audio-pro')->first();
        $this->assertNotNull($category);
        $categoryId = (int) $category['id_category'];

        $this->submit('/admin/categories/' . $categoryId, ['name' => 'Audio Studio'])->assertRedirectTo('/admin/categories');
        $updated = model(CategoryModel::class)->find($categoryId);
        $this->assertSame('Audio Studio', $updated['name']);
        $this->assertSame('audio-pro', $updated['slug']);
        $catalog = $this->get('/katalog');
        $catalog->assertSee('Audio Studio', 'h2');
        $this->assertStringContainsString('id="audio-pro"', $catalog->getBody());
        $this->submit('/admin/categories', ['name' => 'Audio  Pro'])->assertRedirectTo('/admin/categories/new');
        $this->assertCount(1, model(CategoryModel::class)->findAll());

        $fields = ['name' => 'Headphone Uji', 'id_category' => (string) $categoryId, 'price' => '420000.25', 'stock' => '4', 'status' => 'tersedia'];
        $this->submit('/admin/products', ['id_category' => '99999', 'stock' => '-1', 'price' => '2.333', 'status' => 'bogus'] + $fields)
            ->assertRedirectTo('/admin/products/new');
        $this->assertCount(4, session()->getFlashdata('catalogErrors'));
        $this->assertCount(0, model(ProductModel::class)->findAll());

        $this->submit('/admin/products', $fields)->assertRedirect();
        $product = model(ProductModel::class)->where('slug', 'headphone-uji')->first();
        $this->assertNotNull($product);
        $productId = (int) $product['id_product'];
        $this->get('/admin/products/' . $productId . '/edit')->assertSee('Headphone Uji');
        $this->get('/admin/products?stock=low')->assertSee('Headphone Uji');
        $this->get('/katalog')->assertSee('Rp420.000,25');

        $this->submit('/admin/categories/' . $categoryId . '/delete')->assertRedirectTo('/admin/categories');
        $this->assertStringContainsString('masih dipakai', session()->getFlashdata('catalogErrors')[0]);
        $this->assertNotNull(model(CategoryModel::class)->find($categoryId));

        $this->submit('/admin/products/' . $productId, ['stock' => '0', 'version' => (string) $product['version']] + $fields)->assertRedirect();
        $this->get('/admin/products?stock=empty')->assertSee('Headphone Uji');
        $this->get('/katalog')->assertSee('Habis');
        $version = (string) model(ProductModel::class)->find($productId)['version'];
        $this->submit('/admin/products/' . $productId, ['stock' => '0', 'status' => 'tidak_tersedia', 'version' => $version] + $fields)->assertRedirect();
        $this->get('/katalog')->assertDontSee('Headphone Uji');
        $this->get('/')->assertDontSee('Headphone Uji');

        $this->signIn('admin');
        $this->submit('/admin/products/' . $productId . '/delete')->assertRedirectTo('/admin/products');
        $this->assertNull(model(ProductModel::class)->find($productId));
        $this->submit('/admin/categories/' . $categoryId . '/delete')->assertRedirectTo('/admin/categories');
        $this->assertNull(model(CategoryModel::class)->find($categoryId));
    }

    public function testOlderEditCannotOverwriteAnUpdateInTheSameSecond(): void
    {
        Time::setTestNow('2026-12-02 10:10:10');
        try {
            $this->signIn('operator');
            $categoryId = model(CategoryModel::class)->insert(['name' => 'Audio', 'slug' => 'audio']);
            $fields = [
                'id_category' => (string) $categoryId, 'name' => 'Headphone Uji',
                'price' => '400000', 'stock' => '6', 'status' => ProductModel::AVAILABLE,
            ];
            $this->submit('/admin/products', $fields)->assertRedirect();
            $products = model(ProductModel::class);
            $before = $products->first();
            $update = '/admin/products/' . $before['id_product'];
            $edit = $update . '/edit';
            $version = (string) $before['version'];

            $first = $this->get($edit);
            $second = $this->get($edit);
            foreach ([$first, $second] as $form) {
                $this->assertStringContainsString('name="version" value="' . $version . '"', $form->getBody());
            }

            $this->submit($update, ['price' => '450000', 'stock' => '0', 'status' => ProductModel::UNAVAILABLE, 'version' => $version] + $fields)
                ->assertRedirectTo($edit);
            $current = $products->first();
            $this->assertSame($before['updated_at'], $current['updated_at']);
            $this->assertSame((int) $version + 1, (int) $current['version']);

            $this->submit($update, ['price' => '500000', 'version' => $version] + $fields)->assertRedirectTo($edit);
            $this->assertSame($current, $products->first());
            $this->assertStringContainsString('Produk sudah diubah', session()->getFlashdata('catalogErrors')[0]);
            $this->assertNull(session()->getFlashdata('_ci_old_input'));
        } finally {
            Time::setTestNow();
        }
    }

    public function testPaginationPreservesSearchCategoryAndStock(): void
    {
        $this->signIn('admin');
        $categories = model(CategoryModel::class);
        $categoryId = $categories->insert(['name' => 'Pilihan', 'slug' => 'pilihan']);
        $otherId = $categories->insert(['name' => 'Lainnya', 'slug' => 'lainnya']);
        $products = model(ProductModel::class);

        foreach (range(1, 11) as $index) {
            $products->insert([
                'name' => sprintf('Kamera %02d', $index), 'slug' => 'kamera-' . $index,
                'id_category' => $categoryId, 'price' => 1, 'stock' => 5,
            ]);
        }
        $products->insert(['name' => 'Kamera Lain', 'slug' => 'kamera-lain', 'id_category' => $otherId, 'stock' => 2]);
        $products->insert(['name' => 'Kamera Penuh', 'slug' => 'kamera-penuh', 'id_category' => $categoryId, 'stock' => 6]);
        $products->insert(['name' => 'Radio', 'slug' => 'radio', 'id_category' => $categoryId, 'stock' => 2]);

        $path = '/admin/products?q=Kamera&category=' . $categoryId . '&stock=low';
        $first = $this->get($path);
        $first->assertSee('Kamera 01');
        $first->assertDontSee('Kamera 11');
        $this->assertStringContainsString('q=Kamera&amp;category=' . $categoryId . '&amp;stock=low&amp;page=2', $first->getBody());

        Services::resetSingle('pager');
        $second = $this->get($path . '&page=2');
        $second->assertSee('Kamera 11');
        foreach (['Kamera 01', 'Kamera Lain', 'Kamera Penuh', 'Radio'] as $name) {
            $second->assertDontSee($name);
        }
    }

    public function testOnlyPhotoOwnerCanManageGalleryAndPrimaryIsReplaced(): void
    {
        $this->signIn('operator');
        $category = model(CategoryModel::class)->insert(['name' => 'Audio', 'slug' => 'audio']);
        $products = model(ProductModel::class);
        $id = $products->insert(['name' => 'Produk A', 'slug' => 'produk-a', 'id_category' => $category]);
        $other = $products->insert(['name' => 'Produk B', 'slug' => 'produk-b', 'id_category' => $category]);
        $images = model(ProductImageModel::class);
        $image = ['filename' => 'collection-studio.png', 'demo_frame' => 'top-left'];
        $original = $images->insert($image + ['id_product' => $id, 'is_primary' => 1]);
        $replacement = $images->insert($image + ['id_product' => $id]);
        $foreign = $images->insert($image + ['id_product' => $other, 'is_primary' => 1]);

        $base = '/admin/products/' . $id . '/photos/';
        $this->submit($base . $replacement . '/primary')->assertRedirect();
        $this->assertNull($images->find($original)['is_primary']);
        $this->assertSame(1, (int) $images->find($replacement)['is_primary']);
        $this->submit($base . $replacement . '/delete')->assertRedirect();
        $this->assertNull($images->find($replacement));
        $this->assertSame(1, (int) $images->find($original)['is_primary']);

        $this->expectException(PageNotFoundException::class);
        $this->submit($base . $foreign . '/delete');
    }

    public function testMutationRequiresCsrfToken(): void
    {
        $this->signIn('admin');
        $this->expectException(SecurityException::class);
        $this->post('/admin/products/1/delete', []);
    }

    private function signIn(string $role): void
    {
        $this->db->table('users')->insert([
            'name' => ucfirst($role),
            'email' => $role . '@example.test',
            'password' => 'unused-by-session-test',
            'role' => $role,
        ]);
        $this->withSession(['user_id' => (int) $this->db->insertID(), 'isLoggedIn' => true]);
    }

    private function submit(string $path, array $fields = []): TestResponse
    {
        return $this->post($path, $fields + [csrf_token() => service('security')->generateHash()]);
    }
}
