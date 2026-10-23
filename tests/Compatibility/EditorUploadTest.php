<?php

namespace Dcat\Admin\Tests\Compatibility;

use Dcat\Admin\Form\Field\Editor;
use Dcat\Admin\Form\Field\Markdown;
use Dcat\Admin\Http\Controllers\EditorMDController;
use Dcat\Admin\Http\Controllers\TinymceController;
use Dcat\Admin\Support\EditorUpload;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Orchestra\Testbench\TestCase;

class EditorUploadTest extends TestCase
{
    private array $temporaryFiles = [];

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j7x0AAAAASUVORK5CYII=';

    protected function getPackageProviders($app)
    {
        return [\Dcat\Admin\AdminServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $app['config']->set('admin', require __DIR__.'/../../config/admin.php');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('session.driver', 'array');
        $app['config']->set('app.key', 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('editor-fixture');
        config(['admin.upload.disk' => 'editor-fixture']);
        $session = $this->app['session']->driver();
        $session->start();
        $this->app['request']->setLaravelSession($session);
    }

    private function request(array $input = [], ?UploadedFile $file = null, string $field = 'file'): Request
    {
        $request = Request::create('/editor/upload', 'POST', $input, [], $file ? [$field => $file] : []);
        $request->setLaravelSession($this->app['session']->driver());

        return $request;
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function uploaded(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'dcat-editor-image-');
        file_put_contents($path, $content);
        $this->temporaryFiles[] = $path;

        return new UploadedFile($path, $name, 'image/png', null, true);
    }

    private function image(string $name = 'test.png', string $suffix = ''): UploadedFile
    {
        return $this->uploaded($name, base64_decode(self::PNG).$suffix);
    }

    private function assertRejected(Request $request, string $error, string $editor = 'tinymce', string $field = 'file'): void
    {
        try {
            EditorUpload::store($request, $editor, $field);
            $this->fail('Expected an invalid upload to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($error, $exception->errors());
        }
        $this->assertSame([], Storage::disk('editor-fixture')->allFiles());
    }

    public function testValidImageUsesTheServerConfiguredStorageAndContentExtension(): void
    {
        $context = EditorUpload::context('tinymce', 'editor-fixture', 'custom/images');
        $response = (new TinymceController())->upload($this->request(['_upload_context' => $context], $this->image('supplied-name.jpeg')));
        $files = Storage::disk('editor-fixture')->allFiles();
        $this->assertCount(1, $files);
        $this->assertMatchesRegularExpression('~^custom/images/[a-zA-Z0-9]{40}\.png$~', $files[0]);
        $this->assertSame(base64_decode(self::PNG), Storage::disk('editor-fixture')->get($files[0]));
        $this->assertSame(['location' => Storage::disk('editor-fixture')->url($files[0])], $response);
    }

    public function testMarkdownKeepsItsResponseFormatWithTheSameImageValidation(): void
    {
        $context = EditorUpload::context('markdown', null, 'markdown/images');
        $response = (new EditorMDController())->upload($this->request(['_upload_context' => $context], $this->image(), 'editormd-image-file'));
        $files = Storage::disk('editor-fixture')->allFiles();
        $this->assertCount(1, $files);
        $this->assertSame(['success' => 1, 'url' => Storage::disk('editor-fixture')->url($files[0])], $response);
    }

    public function testInvalidRequestsReturnJsonEvenWithoutAnAcceptHeader(): void
    {
        foreach ([TinymceController::class, EditorMDController::class] as $controller) {
            $response = (new $controller())->upload($this->request());
            $this->assertSame(422, $response->getStatusCode());
            $this->assertSame('application/json', $response->headers->get('Content-Type'));
            $this->assertStringContainsString('Reload the editor', $response->getContent());
        }
    }

    public function testFileContentExtensionAndSizeAreValidatedBeforeStorage(): void
    {
        $context = EditorUpload::context('tinymce', null, 'tinymce/images');
        foreach ([
            null,
            $this->uploaded('fake.png', 'ordinary text, not an image'),
            $this->image('image.php'),
            $this->uploaded('drawing.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            $this->image('large.png', str_repeat('x', 5120 * 1024)),
        ] as $file) {
            $this->assertRejected($this->request(['_upload_context' => $context], $file), 'file');
        }
    }

    public function testStorageParametersCannotOverrideTheAuthenticatedContext(): void
    {
        $context = EditorUpload::context('tinymce', null, 'tinymce/images');
        foreach ([
            ['disk' => 'local'], ['disk' => ['local']],
            ['dir' => '../outside'], ['dir' => '/different'], ['dir' => ['nested']],
            ['_upload_context' => 'altered'],
        ] as $change) {
            $this->assertRejected($this->request(array_merge(['_upload_context' => $context], $change), $this->image()), '_upload_context');
        }
        $this->assertRejected($this->request([], $this->image()), '_upload_context');
        $this->assertRejected($this->request(['_upload_context' => EditorUpload::context('markdown', null, 'markdown/images')], $this->image()), '_upload_context');
    }

    public function testContextsAreBoundToTheSessionAndExpireAfterNormalLongEditing(): void
    {
        $context = EditorUpload::context('tinymce', null, 'tinymce/images');
        $originalToken = $this->app['session']->driver()->token();
        $this->app['session']->driver()->regenerateToken();
        $this->assertRejected($this->request(['_upload_context' => $context], $this->image()), '_upload_context');
        $this->app['session']->driver()->put('_token', $originalToken);
        $this->travel(8)->hours();
        $this->assertRejected($this->request(['_upload_context' => $context], $this->image()), '_upload_context');
        $fresh = EditorUpload::context('tinymce', null, 'tinymce/images');
        $this->assertIsString(EditorUpload::store($this->request(['_upload_context' => $fresh], $this->image()), 'tinymce', 'file'));
    }

    public function testFieldsPreserveDiskAndDirectoryConfigurationInGeneratedContexts(): void
    {
        foreach ([Editor::class => 'tinymce', Markdown::class => 'markdown'] as $class => $type) {
            $field = (new $class('body'))->disk('editor-fixture')->imageDirectory('configured/nested');
            $method = new \ReflectionMethod($field, 'formatUrl');
            parse_str(parse_url($method->invoke($field, 'https://example.test/upload'), PHP_URL_QUERY), $query);
            $this->assertSame('editor-fixture', $query['disk']);
            $this->assertSame('configured/nested', $query['dir']);
            $name = $type === 'markdown' ? 'editormd-image-file' : 'file';
            $url = EditorUpload::store($this->request($query, $this->image(), $name), $type, $name);
            $this->assertStringContainsString('/configured/nested/', $url);
        }
        $this->assertCount(2, Storage::disk('editor-fixture')->allFiles());
    }

    public function testTraversalCannotBeAuthorizedThroughAConfiguredDirectory(): void
    {
        foreach (['../outside', 'nested/../../outside', 'nested\\outside', "nested\0outside"] as $directory) {
            try {
                EditorUpload::context('tinymce', null, $directory);
                $this->fail('Expected an invalid configured directory to be rejected.');
            } catch (\InvalidArgumentException $exception) {
                $this->assertSame('Invalid editor upload storage target.', $exception->getMessage());
            }
        }
    }
    public function testTinyMceEightOptionsUseAvailableLocalesAndSupportedToolbarNames(): void
    {
        foreach (['zh_CN' => 'zh-CN', 'zh_TW' => 'zh-TW', 'en_US' => 'en', 'fr' => 'fr-FR', 'unknown' => 'en'] as $locale => $expected) {
            config(['app.locale' => $locale]);
            $field = (new Editor('body'))->imageUrl('upload');
            $options = (new \ReflectionMethod($field, 'formatOptions'))->invoke($field);
            $this->assertSame($expected, $options['language']);
            $this->assertSame('gpl', $options['license_key']);
            $this->assertStringContainsString('styles | fontsize', $options['toolbar'][0]);
            $this->assertStringNotContainsString('styleselect', implode(' ', $options['toolbar']));
            foreach ($options['plugins'] as $plugin) {
                $this->assertFileExists(dirname((new \ReflectionClass(Editor::class))->getFileName(), 4).'/resources/dist/dcat/plugins/tinymce/plugins/'.$plugin.'/plugin.min.js');
            }
        }
    }

}
