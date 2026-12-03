<?php

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

function davHeaders(User $user, string $secret): array
{
    return ['HTTPS' => 'on', 'HTTP_AUTHORIZATION' => 'Basic '.base64_encode($user->email.':'.$secret)];
}

test('a WebDAV save keeps the original and attributes the new version', function (): void {
    $alex = User::factory()->create(['name' => 'Alex']);
    $sam = User::factory()->create(['name' => 'Sam']);
    foreach ([$alex, $sam] as $user) {
        $user->forceFill(['document_role' => 'editor', 'dav_secret_hash' => hash('sha256', 'test-document-key')])->save();
    }
    $first = davHeaders($alex, 'test-document-key');
    $second = davHeaders($sam, 'test-document-key');

    $this->call('GET', 'https://localhost/dav/', server: ['HTTPS' => 'on'])->assertUnauthorized();
    $this->call('PUT', 'https://localhost/dav/Budget.xlsx', server: $first, content: 'original')->assertCreated();
    $this->call('PROPFIND', 'https://localhost/dav/', server: $first + ['HTTP_DEPTH' => '1'])->assertStatus(207)->assertSee('Budget.xlsx');
    $this->call('PUT', 'https://localhost/dav/Budget.xlsx', server: $second, content: 'revised')->assertNoContent();
    $this->call('GET', 'https://localhost/dav/Budget.xlsx', server: $first)->assertOk()->assertStreamedContent('revised');
    expect(DB::table('document_versions')->orderBy('version')->pluck('saved_by')->all())->toBe(['Alex', 'Sam'])
        ->and(DB::table('document_versions')->where('version', 1)->value('content'))->toBe(base64_encode('original'));

    $this->actingAs($alex)->get('/dashboard?view=grid&history=1')->assertInertia(fn (Assert $page) => $page
        ->component('Dashboard')->where('view', 'grid')->where('documents.data.0.name', 'Budget.xlsx')
        ->where('selectedDocument.saved_by', 'Sam')->missing('history'));
});

test('an exclusive WebDAV lock blocks another saver and allows the holder to save', function (): void {
    $actor = User::factory()->create();
    $actor->forceFill(['document_role' => 'editor', 'dav_secret_hash' => hash('sha256', 'test-document-key')])->save();
    $headers = davHeaders($actor, 'test-document-key');
    $this->call('PUT', 'https://localhost/dav/Policy.docx', server: $headers, content: 'first')->assertCreated();

    $lock = $this->call('LOCK', 'https://localhost/dav/Policy.docx', server: $headers, content: '<d:lockinfo xmlns:d="DAV:"><d:lockscope><d:exclusive/></d:lockscope><d:locktype><d:write/></d:locktype><d:owner>Staff</d:owner></d:lockinfo>')->assertOk();
    $token = $lock->headers->get('Lock-Token');
    $this->call('PUT', 'https://localhost/dav/Policy.docx', server: $headers, content: 'unauthorized change')->assertStatus(423);
    $this->call('PUT', 'https://localhost/dav/Policy.docx', server: $headers + ['HTTP_IF' => '('.$token.')'], content: 'approved change')->assertNoContent();
    $this->call('UNLOCK', 'https://localhost/dav/Policy.docx', server: $headers + ['HTTP_LOCK_TOKEN' => $token])->assertNoContent();
});

test('an authorized dashboard paginates files and an unapproved account cannot see them', function (): void {
    $actor = User::factory()->create();
    $actor->forceFill(['document_role' => 'editor', 'dav_secret_hash' => hash('sha256', 'test-document-key')])->save();
    foreach (range(1, 13) as $number) {
        $this->call('PUT', 'https://localhost/dav/Document-'.str_pad((string) $number, 2, '0', STR_PAD_LEFT).'.docx',
            server: davHeaders($actor, 'test-document-key'), content: 'content')->assertCreated();
    }

    $this->actingAs($actor)->get('/dashboard?view=grid&page=2')->assertInertia(fn (Assert $page) => $page
        ->where('documents.total', 13)->where('documents.current_page', 2)
        ->has('documents.data', 1)->where('documents.data.0.name', 'Document-13.docx'));

    $this->actingAs(User::factory()->create())->get('/dashboard?history=1')->assertInertia(fn (Assert $page) => $page
        ->where('staff', false)->has('documents.data', 0)->missing('history'));
});

test('shared and restricted documents enforce separate read and write permissions', function (): void {
    $admin = User::factory()->create(['document_role' => 'admin', 'dav_secret_hash' => hash('sha256', 'test-document-key')]);
    $editor = User::factory()->create(['document_role' => 'editor', 'dav_secret_hash' => hash('sha256', 'test-document-key')]);
    $reader = User::factory()->create(['document_role' => 'viewer', 'dav_secret_hash' => hash('sha256', 'test-document-key')]);
    $root = 'https://localhost/dav/';
    $this->call('PUT', $root.'Shared.pdf', server: davHeaders($admin, 'test-document-key'), content: 'sample')->assertCreated();
    $this->call('PUT', $root.'Restricted.docx', server: davHeaders($admin, 'test-document-key'), content: 'sample')->assertCreated();
    $restricted = DB::table('documents')->where('name', 'Restricted.docx')->value('id');

    $this->actingAs($editor)->get('/admin/documents')->assertForbidden();
    $this->actingAs($admin)->patch("/admin/documents/$restricted", ['name' => 'Restricted.docx', 'restricted' => true])->assertRedirect();
    $readerHeaders = davHeaders($reader, 'test-document-key');
    $this->call('GET', $root.'Shared.pdf', server: $readerHeaders)->assertOk();
    $this->call('PUT', $root.'Shared.pdf', server: $readerHeaders, content: 'unapproved update')->assertForbidden();
    $this->call('GET', $root.'Restricted.docx', server: $readerHeaders)->assertNotFound();
    $this->call('PROPFIND', $root, server: $readerHeaders + ['HTTP_DEPTH' => '1'])->assertStatus(207)
        ->assertSee('Shared.pdf')->assertDontSee('Restricted.docx');
    $this->actingAs($reader)->get('/dashboard?history='.$restricted)->assertInertia(fn (Assert $page) => $page
        ->where('documents.total', 1)->missing('history'));

    $this->actingAs($admin)->put("/admin/documents/$restricted/permissions", ['email' => $reader->email, 'level' => 'read'])->assertRedirect();
    $this->call('GET', $root.'Restricted.docx', server: $readerHeaders)->assertOk();
    $this->call('PUT', $root.'Restricted.docx', server: $readerHeaders, content: 'unapproved update')->assertForbidden();
    $this->put("/admin/documents/$restricted/permissions", ['email' => $reader->email, 'level' => 'edit'])->assertRedirect();
    $this->call('PUT', $root.'Restricted.docx', server: $readerHeaders, content: 'approved update')->assertNoContent();
    $this->put("/admin/documents/$restricted/permissions", ['email' => $reader->email, 'level' => 'none'])->assertRedirect();
    $this->call('GET', $root.'Restricted.docx', server: $readerHeaders)->assertNotFound();
    $this->call('PUT', $root.'Restricted.docx', server: davHeaders($editor, 'test-document-key'), content: 'unapproved editor update')->assertForbidden();
});

test('administrators can issue and revoke a staff WebDAV key without sharing its hash', function (): void {
    $admin = User::factory()->create(['document_role' => 'admin']);
    $reader = User::factory()->create(['document_role' => 'viewer']);
    $this->actingAs($reader)->post("/admin/documents/staff/$reader->id/key", ['action' => 'issue'])->assertForbidden();
    $issue = $this->actingAs($admin)->post("/admin/documents/staff/$reader->id/key", ['action' => 'issue'])
        ->assertRedirect()->assertSessionHas('issued_document_key');
    $secret = $issue->getSession()->get('issued_document_key')['value'];
    $this->call('PROPFIND', 'https://localhost/dav/', server: davHeaders($reader, $secret) + ['HTTP_DEPTH' => '0'])->assertStatus(207);
    $this->get('/admin/documents')->assertInertia(fn (Assert $page) => $page
        ->component('DocumentAdmin')->missing('staff.data.0.dav_secret_hash'));
    $this->post("/admin/documents/staff/$reader->id/key", ['action' => 'revoke'])->assertRedirect();
    $this->call('PROPFIND', 'https://localhost/dav/', server: davHeaders($reader, $secret) + ['HTTP_DEPTH' => '0'])->assertUnauthorized();
});

test('a signed-in reader can preview a PDF and edit only a document opened with a scoped session', function (): void {
    $editor = User::factory()->create(['document_role' => 'editor', 'dav_secret_hash' => hash('sha256', 'test-document-key')]);
    $root = 'https://localhost/dav/';
    $headers = davHeaders($editor, 'test-document-key');
    $this->call('PUT', $root.'Policy%20Draft.docx', server: $headers, content: 'original')->assertCreated();
    $this->call('PUT', $root.'Another.pdf', server: $headers, content: '%PDF-1.4')->assertCreated();

    $file = DB::table('documents')->where('name', 'Policy Draft.docx')->first();
    $pdf = DB::table('documents')->where('name', 'Another.pdf')->first();
    $response = $this->actingAs($editor)->postJson("/documents/$file->id/open")->assertOk();
    $url = 'https://localhost'.parse_url($response->json('address'), PHP_URL_PATH);
    $scope = substr($url, 0, strrpos($url, '/') + 1);

    $this->call('PROPFIND', $scope, server: ['HTTP_DEPTH' => '1'])->assertStatus(207)->assertSee('Policy%20Draft.docx')->assertDontSee('Another.pdf');
    $this->call('PUT', $url, content: 'revised from desktop')->assertNoContent();
    $this->call('GET', $scope.'Another.pdf')->assertNotFound();
    $this->call('PUT', $scope.'New.docx', content: 'unexpected')->assertNotFound();
    $this->call('DELETE', $url)->assertStatus(405);
    $this->get("/documents/$pdf->id/preview")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get("/documents/$file->id/preview")->assertNotFound();

    $editor->forceFill(['document_role' => 'viewer'])->save();
    $this->call('PUT', $url, content: 'not allowed now')->assertForbidden();
    $editor->forceFill(['document_role' => null])->save();
    $this->call('GET', $url)->assertNotFound();
});

test('an account can save the default editor and Word links use that choice', function (): void {
    $user = User::factory()->create(['document_role' => 'editor', 'dav_secret_hash' => hash('sha256', 'test-document-key')]);
    $headers = davHeaders($user, 'test-document-key');
    $this->call('PUT', 'https://localhost/dav/Policy.docx', server: $headers, content: 'document')->assertCreated();
    $this->call('PUT', 'https://localhost/dav/Guide.pdf', server: $headers, content: '%PDF-1.4')->assertCreated();
    $word = DB::table('documents')->where('name', 'Policy.docx')->value('id');
    $pdf = DB::table('documents')->where('name', 'Guide.pdf')->value('id');

    $this->actingAs($user)->get('/settings/desktop-editor')->assertInertia(fn (Assert $page) => $page
        ->component('settings/DesktopEditor')->where('editor', 'libreoffice'));
    $this->patch('/settings/desktop-editor', ['editor' => 'office'])->assertRedirect();
    $this->postJson("/documents/$word/open")->assertOk()->assertJsonPath('editor', 'office');
    $this->postJson("/documents/$pdf/open")->assertOk()->assertJsonPath('editor', 'libreoffice');
    $this->postJson("/documents/$word/open", ['desktop' => true])->assertConflict();
});

test('an editor cannot overwrite a newer revision and staff can retrieve the original bytes', function (): void {
    $editor = User::factory()->create([
        'document_role' => 'editor',
        'dav_secret_hash' => hash('sha256', 'test-document-key'),
    ]);
    $this->call('PUT', 'https://localhost/dav/Policy.odt', server: davHeaders($editor, 'test-document-key'), content: "original\x01")->assertCreated();
    $document = DB::table('documents')->where('name', 'Policy.odt')->value('id');

    $this->actingAs($editor);
    $first = 'https://localhost'.parse_url($this->postJson("/documents/$document/open")->json('address'), PHP_URL_PATH);
    $second = 'https://localhost'.parse_url($this->postJson("/documents/$document/open")->json('address'), PHP_URL_PATH);
    $this->call('PUT', $first, content: 'first changed save')->assertNoContent();
    $this->call('PUT', $second, content: 'stale changes')->assertStatus(412);
    $this->call('PUT', $first, content: 'second changed save')->assertNoContent();
    expect(DB::table('documents')->where('id', $document)->value('version'))->toBe(3);
    $this->get("/admin/documents/$document/versions/1")->assertForbidden();
    $this->get("/documents/$document/versions/1")->assertForbidden();
    $admin = User::factory()->create(['document_role' => 'admin']);
    $this->get('/admin/documents/'.$document)->assertForbidden();
    $this->actingAs($admin)->get('/admin/documents?q=&document='.$document)
        ->assertRedirect(route('document-admin.show', ['document' => $document]));
    $this->get('/admin/documents/'.$document)
        ->assertInertia(fn (Assert $page) => $page->component('DocumentAdmin')->where('history.data.0.version', 3));
    $this->get("/admin/documents/$document/versions/1")->assertOk()
        ->assertHeader('Content-Type', 'application/vnd.oasis.opendocument.text')
        ->assertContent("original\x01");

    DB::table('documents')->where('id', $document)->update(['restricted' => true]);
    $this->actingAs(User::factory()->create(['document_role' => 'viewer']))
        ->get("/documents/$document/versions/1")->assertForbidden();
});

test('staff can add a file without overwriting an existing document and admins can restrict sharing', function (): void {
    $editor = User::factory()->create(['document_role' => 'editor']);
    $reader = User::factory()->create(['document_role' => 'viewer']);
    $admin = User::factory()->create(['document_role' => 'admin']);
    $pdf = fn () => UploadedFile::fake()->createWithContent('Minutes.pdf', "%PDF-1.4\nfixture");
    $this->actingAs($reader)->post('/documents', ['file' => $pdf()])->assertForbidden();
    $this->actingAs($editor)->post('/documents', ['file' => $pdf(), 'restricted' => true])->assertForbidden();
    $this->post('/documents', ['file' => $pdf(), 'name' => 'Board minutes'])->assertRedirect();
    $file = DB::table('documents')->where('name', 'Board minutes.pdf')->first();
    expect($file->version)->toBe(1)->and($file->saved_by)->toBe($editor->name);

    $this->post('/documents', ['file' => $pdf(), 'name' => 'Board minutes'])->assertSessionHasErrors('name');
    expect(DB::table('document_versions')->where('document_id', $file->id)->count())->toBe(1);
    $this->post('/documents', ['file' => UploadedFile::fake()->createWithContent('Fake.pdf', 'plain text')])->assertSessionHasErrors('file');

    $this->actingAs($admin)->post('/documents', ['file' => $pdf(), 'name' => 'Private minutes', 'restricted' => true])->assertRedirect();
    $private = DB::table('documents')->where('name', 'Private minutes.pdf')->first();
    $this->actingAs($reader)->get('/dashboard?history='.$private->id)->assertInertia(fn (Assert $page) => $page->where('selectedDocument', null));
    $this->actingAs($admin)->patch('/admin/documents/'.$private->id, ['name' => 'Renamed minutes.pdf', 'restricted' => true])->assertRedirect();
    $this->put('/admin/documents/'.$private->id.'/permissions', ['email' => $reader->email, 'level' => 'read'])->assertRedirect();
    $this->actingAs($reader)->get('/dashboard?history='.$private->id)->assertInertia(fn (Assert $page) => $page
        ->where('selectedDocument.name', 'Renamed minutes.pdf')->where('selectedDocument.can_edit', false));
});

test('an administrator can restore an earlier revision without rewriting history', function (): void {
    $owner = User::factory()->create(['document_role' => 'admin', 'dav_secret_hash' => hash('sha256', 'test-document-key')]);
    $reader = User::factory()->create(['document_role' => 'viewer']);
    $headers = davHeaders($owner, 'test-document-key');
    $path = 'https://localhost/dav/Policy.odt';
    $this->call('PUT', $path, server: $headers, content: 'first')->assertCreated();
    $this->call('PUT', $path, server: $headers, content: 'second')->assertNoContent();
    $id = DB::table('documents')->where('name', 'Policy.odt')->value('id');
    $restore = "/admin/documents/$id/versions/1/restore";

    $this->actingAs($reader)->post($restore, ['current_version' => 2])->assertForbidden();
    $this->actingAs($owner)->post($restore, ['current_version' => 1])->assertSessionHasErrors('current_version');
    $lock = $this->call('LOCK', $path, server: $headers, content: '<d:lockinfo xmlns:d="DAV:"><d:lockscope><d:exclusive/></d:lockscope><d:locktype><d:write/></d:locktype><d:owner>Staff</d:owner></d:lockinfo>')->assertOk();
    $this->post($restore, ['current_version' => 2])->assertSessionHasErrors('version');
    $this->call('UNLOCK', $path, server: $headers + ['HTTP_LOCK_TOKEN' => $lock->headers->get('Lock-Token')])->assertNoContent();

    $this->post($restore, ['current_version' => 2])->assertRedirect()->assertSessionHasNoErrors();
    $revisions = DB::table('document_versions')->where('document_id', $id)->orderBy('version')->get();
    expect($revisions->pluck('content')->all())->toBe([base64_encode('first'), base64_encode('second'), base64_encode('first')])
        ->and($revisions[2]->event)->toBe('restored')
        ->and($revisions[2]->restored_from_version)->toBe(1)
        ->and($revisions[2]->actor_id)->toBe($owner->id);
    $this->get("/documents/$id/versions/2")->assertOk()->assertContent('second');
    $this->call('GET', $path, server: $headers)->assertOk()->assertStreamedContent('first');
});
