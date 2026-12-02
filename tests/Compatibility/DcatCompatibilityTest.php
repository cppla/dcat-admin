<?php

namespace Dcat\Admin\Tests\Compatibility;

use Composer\InstalledVersions;
use Dcat\Admin\Admin;
use Dcat\Admin\Extend\Manager;
use Dcat\Admin\Extend\VersionManager;
use Dcat\Admin\Grid;
use Dcat\Admin\Grid\Column;
use Dcat\Admin\Grid\Displayers\Image;
use Dcat\Admin\Http\Controllers\MenuController;
use Dcat\Admin\Layout\Menu as MenuBuilder;
use Dcat\Admin\Models\Menu;
use Dcat\Admin\Models\Permission;
use Dcat\Admin\Models\Role;
use Dcat\Admin\Show;
use Dcat\Admin\Show\Field;
use Dcat\Admin\Support\Helper;
use Dcat\Admin\Widgets\Dump;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\Repository;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Fluent;
use OpenSpout\Reader\XLSX\Reader;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class DcatCompatibilityTest extends TestCase
{
    public function testVersionMatchesTheInstalledComposerRelease(): void
    {
        $this->assertSame(InstalledVersions::getPrettyVersion('dcat/laravel-admin'), Admin::VERSION);
    }

    protected function getPackageProviders($app)
    {
        return [\Dcat\Admin\AdminServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('admin', require __DIR__.'/../../config/admin.php');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
    }

    public function testGridExportRetainsItsFiltersAcrossChunksWithoutDeprecations(): void
    {
        $role = new Role();
        Schema::create($role->getTable(), function (Blueprint $table) {
            $table->increments('id');
            $table->string('name');
        });
        $role->newQuery()->insert([
            ['id' => 1, 'name' => 'export'],
            ['id' => 2, 'name' => 'skip'],
            ['id' => 3, 'name' => 'export'],
        ]);

        $grid = new Grid($role);
        $grid->model()->where('name', 'export')->orderBy('id')->forPage(9, 1);
        $driver = $grid->export()->driver()->withScope(Grid\Exporter::SCOPE_ALL);

        set_error_handler(static function (int $level, string $message, string $file, int $line): never {
            throw new \ErrorException($message, 0, $level, $file, $line);
        }, E_DEPRECATED);
        try {
            $this->assertSame([1], array_column($driver->buildData(1, 1), 'id'));
            $this->assertSame([3], array_column($driver->buildData(2, 1), 'id'));
            $this->assertSame([], $driver->buildData(3, 1));
        } finally {
            restore_error_handler();
        }
    }

    public static function changesBetweenExportPages(): array
    {
        return [['insert'], ['leave filter']];
    }

    #[DataProvider('changesBetweenExportPages')]
    public function testGridExportsOneSnapshotInTheRequestedOrder(string $change): void
    {
        $database = tempnam(sys_get_temp_dir(), 'dcat-grid-db-');
        $xlsx = tempnam(sys_get_temp_dir(), 'dcat-grid-xlsx-');
        $config = ['driver' => 'sqlite', 'database' => $database, 'journal_mode' => 'WAL'];
        config(['database.connections.export' => $config, 'database.connections.writer' => $config]);
        try {
            $role = (new Role())->setConnection('export');
            $table = $role->getTable();
            Schema::connection('export')->create($table, function (Blueprint $table) {
                $table->increments('id');
                $table->string('name');
                $table->integer('priority');
            });
            $role->newQuery()->insert([
                ['id' => 1, 'name' => 'show', 'priority' => 1],
                ['id' => 2, 'name' => 'show', 'priority' => 1],
                ['id' => 3, 'name' => 'show', 'priority' => 2],
                ['id' => 4, 'name' => 'show', 'priority' => 2],
                ['id' => 5, 'name' => 'hide', 'priority' => 3],
            ]);
            request()->query->set('_sort', ['column' => 'priority', 'type' => 'desc']);
            $grid = new Grid($role);
            $grid->model()->where('name', 'show')->orderByDesc('id');
            $driver = $grid->export()->titles(['id' => 'ID'])->chunkSize(2)->driver();
            $changed = false;
            $driver->withScope(Grid\Exporter::SCOPE_ALL)->rows(function ($rows) use (&$changed, $change, $table) {
                if (! $changed) {
                    $changed = true;
                    $writer = DB::connection('writer')->table($table);
                    if ($change === 'insert') {
                        $writer->insert(['id' => 6, 'name' => 'show', 'priority' => 3]);
                    } else {
                        $writer->where('id', 3)->update(['name' => 'hide']);
                    }
                }

                return $rows;
            });

            (new \ReflectionMethod($driver, 'writeToFile'))->invoke($driver, $xlsx);
            $this->assertTrue($changed);
            $this->assertSame(0, $role->getConnection()->transactionLevel());
            $reader = new Reader();
            $reader->open($xlsx);
            try {
                $values = [];
                foreach ($reader->getSheetIterator() as $sheet) {
                    foreach ($sheet->getRowIterator() as $row) {
                        $values[] = $row->toArray()[0];
                    }
                }
                $this->assertSame(['ID', 3, 4, 1, 2], $values);
            } finally {
                $reader->close();
            }
        } finally {
            DB::purge('writer');
            DB::purge('export');
            unlink($database);
            unlink($xlsx);
        }
    }

    public function testExtensionUpgradeExcludesInstalledVersionAndPreservesUnknownVersions()
    {
        $manager = new class(new Manager($this->app)) extends VersionManager {
            public function getFileVersions($name)
            {
                return ['1.0.0' => ['first'], '1.1.0' => ['second'], '2.0.0' => ['third']];
            }
        };

        $this->assertSame(['1.1.0', '2.0.0'], array_keys($manager->getNewFileVersions('fixture', '1.0.0')));
        $this->assertSame(['2.0.0'], array_keys($manager->getNewFileVersions('fixture', '1.1.0')));
        $this->assertSame([], $manager->getNewFileVersions('fixture', '2.0.0'));
        $this->assertCount(3, $manager->getNewFileVersions('fixture', '0.9.0'));
        $this->assertCount(3, $manager->getNewFileVersions('fixture'));
    }

    public function testJsonFieldEscapesNestedValuesAndKeysWithoutChangingTypes()
    {
        $payload = ['<img src=x onerror=alert(1)>' => ['text' => '</pre><script>alert(1)</script>', 'enabled' => true, 'count' => 2, 'missing' => null]];
        $field = (new Field('payload', 'Payload'))->setParent(new Show([]));
        $html = (string) $field->value(json_encode($payload))->json()->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        preg_match('/<pre\b[^>]*>(.*?)<\/pre>/s', $html, $match);
        $this->assertSame($payload, json_decode(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true));
        $this->assertStringContainsString('&lt;script&gt;', Dump::make('<script>text</script>')->render());
    }

    public function testImageDisplayEscapesStoredFileUrlAttributes()
    {
        $path = "https://example.test/logo.png' onerror='alert(1)";
        $grid = new Grid([]);
        $image = new Image($path, $grid, new Column('image', 'Image'), new Fluent());
        $html = $image->display();
        $this->assertStringNotContainsString("src='https://example.test/logo.png' onerror=", $html);
        $this->assertStringContainsString('&#039; onerror=&#039;', $html);
        $field = (new Field('image', 'Image'))->setParent(new Show([]));
        $showHtml = (string) $field->value($path)->image()->render();
        $this->assertStringNotContainsString("src='https://example.test/logo.png' onerror=", $showHtml);
        $this->assertStringContainsString('&#039; onerror=&#039;', $showHtml);
    }

    public function testUrlPolicyAllowsLocalAndHttpsPathsAndRejectsExecutableSchemes()
    {
        $this->assertSame('/uploads/image.png', Helper::safeImageUrl('/uploads/image.png'));
        $this->assertSame('https://example.test/a?x=1&y=2', Helper::safeUrl('https://example.test/a?x=1&y=2'));
        $this->assertSame('data:image/png;base64,aGVsbG8=', Helper::safeImageUrl('data:image/png;base64,aGVsbG8='));
        foreach (['javascript:alert(1)', " java\nscript:alert(1)", 'javascript&#58;alert(1)', 'java&#x09;script:alert(1)', 'data:text/html,<script>alert(1)</script>', 'vbscript:msgbox(1)'] as $value) {
            $this->assertSame('#', Helper::safeUrl($value));
            $this->assertSame('', Helper::safeImageUrl($value));
        }
        $this->assertSame('', Helper::safeImageUrl('data:image/svg+xml;base64,PHN2Zz4='));
    }

    public function testMenuSidebarAndEditorEscapeStoredTitlesIconsAndUris()
    {
        $payload = '<img src=x onerror=alert(1)>';
        $item = ['id' => 1, 'parent_id' => 0, 'title' => $payload, 'icon' => "x' onmouseover='alert(1)", 'uri' => 'javascript:alert(1)', 'show' => 1];
        $builder = new class extends MenuBuilder {
            public function visible($item) { return true; }
            public function isActive($item, ?string $path = null) { return false; }
        };
        $html = view('admin::partials.menu', compact('item', 'builder'))->render();
        $this->assertStringNotContainsString($payload, $html);
        $this->assertStringContainsString('&lt;img', $html);
        $this->assertStringNotContainsString('href="javascript:', $html);

        $controller = new class extends MenuController {
            public function treeForTest() { return $this->treeView(); }
        };
        $tree = $controller->treeForTest();
        $callback = (new \ReflectionProperty($tree, 'branchCallback'))->getValue($tree);
        $html = $callback($item);
        $this->assertStringNotContainsString($payload, $html);
        $this->assertStringContainsString('&lt;img', $html);
        $this->assertStringNotContainsString("class='fa x' onmouseover=", $html);
        $this->assertStringNotContainsString('href="javascript:', $html);
    }

    public function testExtensionMetadataCannotInjectHtmlAttributesOrJavascriptLinks()
    {
        $row = new Fluent([
            'logo' => "https://example.test/image.png' onerror='alert(1)",
            'homepage' => 'javascript:alert(1)', 'alias' => '<img src=x onerror=alert(1)>',
            'new_version' => null, 'version' => null, 'type' => null,
        ]);
        $html = view('admin::grid.displayer.extensions.name', [
            'row' => $row, 'value' => 'local/fixture', 'linkIcon' => 'icon-link',
            'enableAction' => '', 'disableAction' => '', 'uninstallAction' => '',
        ])->render();
        $this->assertStringNotContainsString("src='https://example.test/image.png' onerror=", $html);
        $this->assertStringNotContainsString("href='javascript:", $html);
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x', $html);
    }

    public function testLoginOldUsernameAndValidationMessagesRemainEscaped()
    {
        $payload = '"><img src=x onerror=alert(1)>';
        $session = $this->app['session']->driver();
        $session->flashInput(['username' => $payload]);
        $this->app['request']->setLaravelSession($session);
        $errors = (new \Illuminate\Support\ViewErrorBag())->put('default', new \Illuminate\Support\MessageBag(['username' => $payload]));
        $html = view('admin::pages.login', compact('errors'))->render();
        $this->assertStringNotContainsString('<img src=x', $html);
        $this->assertStringContainsString('&lt;img src=x', $html);
    }

    public function testMenuAndPermissionOrderingUsesSortableFiveWithoutCrossingParents()
    {
        config([
            'database.default' => 'dcat_compatibility',
            'database.connections.dcat_compatibility' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'admin.database.connection' => 'dcat_compatibility',
            'admin.menu.cache.enable' => false,
        ]);
        foreach (['admin_menu', 'admin_permissions'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('parent_id')->default(0);
                $table->integer('order')->default(0);
                $table->string('title')->nullable();
                $table->string('name')->nullable();
                $table->string('slug')->nullable();
                $table->timestamps();
            });
        }
        foreach ([Menu::class, Permission::class] as $class) {
            $first = new $class();
            $first->parent_id = 0;
            $first->save();
            $second = new $class();
            $second->parent_id = 0;
            $second->save();
            $child = new $class();
            $child->parent_id = $first->id;
            $child->save();
            $this->assertGreaterThan($first->order, $second->order);
            $second->moveOrderUp();
            $this->assertLessThan($first->fresh()->order, $second->fresh()->order);
            $this->assertSame($first->id, $child->fresh()->parent_id);
            $this->assertFalse($child->moveOrderUp());
        }
    }

    public function testMenuCacheUsesArraysAndRebuildsOnlyItsVersionedNamespace()
    {
        $path = sys_get_temp_dir().'/dcat-menu-cache-'.bin2hex(random_bytes(8));
        $files = new Filesystem();
        $store = new Repository(new FileStore($files, $path, null, false));
        config(['admin.menu.cache.enable' => true, 'cache.default' => 'array']);
        Cache::put('system-setting', ['title' => 'preserve this business setting']);
        $menu = new class extends Menu {
            public $fixtureStore;
            public $fixtureNodes;
            public $fetchCount = 0;
            public function getStore() { return $this->fixtureStore; }
            public function fetchAll() { $this->fetchCount++; return $this->fixtureNodes; }
            public function fixtureKey() { return $this->getCacheKey(); }
        };
        $role = (new Role())->newFromBuilder(['id' => 3, 'name' => 'Reader', 'slug' => 'reader']);
        $role->setRelation('pivot', $menu->roles()->newExistingPivot(['role_id' => 3, 'menu_id' => 7]));
        $node = (new Menu())->newFromBuilder(['id' => 7, 'parent_id' => 0, 'order' => 1, 'title' => 'Fixture menu']);
        $node->setRelation('roles', new Collection([$role]));
        $permission = (new Permission())->newFromBuilder(['id' => 11, 'slug' => 'read-fixture', 'name' => 'Read fixture']);
        $permission->setRelation('pivot', $menu->permissions()->newExistingPivot(['permission_id' => 11, 'menu_id' => 7]));
        $node->setRelation('permissions', new Collection([$permission]));
        $menu->fixtureStore = $store;
        $menu->fixtureNodes = new Collection([$node]);
        $oldKey = str_replace('menus-v2-', 'menus-', $menu->fixtureKey());
        try {
            $store->put($oldKey, 'legacy menu cache is isolated');
            $first = $menu->allNodes();
            $second = $menu->allNodes();
            $this->assertSame(1, $menu->fetchCount);
            $this->assertSame($first->toArray(), $second->toArray());
            $this->assertSame(3, $second->first()->roles->first()->id);
            $this->assertSame(7, $second->first()->roles->first()->pivot->menu_id);
            $this->assertInstanceOf(Role::class, $second->first()->roles->first());
            $this->assertInstanceOf(Permission::class, $second->first()->permissions->first());
            $this->assertSame('read-fixture', $second->first()->permissions->first()->slug);
            $this->assertSame(7, $second->first()->permissions->first()->pivot->menu_id);
            $data = $store->get($menu->fixtureKey());
            $this->assertIsArray($data);
            array_walk_recursive($data, function ($value) { $this->assertFalse(is_object($value)); });
            $this->assertSame('legacy menu cache is isolated', $store->get($oldKey));
            $this->assertSame(['title' => 'preserve this business setting'], Cache::get('system-setting'));
        } finally {
            $files->deleteDirectory($path);
        }
    }
}
