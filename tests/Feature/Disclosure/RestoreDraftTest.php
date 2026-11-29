<?php

declare(strict_types=1);

use App\Modules\Disclosure\Actions\DiscardDraft;
use App\Modules\Disclosure\Actions\RestoreDraft;
use App\Modules\Disclosure\Actions\StartContentDraft;
use App\Modules\Disclosure\Actions\StartPolicyDraft;
use App\Modules\Disclosure\Enums\DocumentKind;
use App\Modules\Disclosure\Http\Requests\RestoreDraftRequest;
use App\Modules\Disclosure\Models\Document;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

mutates(RestoreDraft::class, DiscardDraft::class, RestoreDraftRequest::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    workIn($this->tenant);
    $this->restoreUrl = fn (string $id): string => route('tenant.disclosure.drafts.restore', [$this->tenant, $id]);
});

it('keeps a discarded draft aside so it can come back as it was', function (): void {
    Log::spy();
    $draft = resolve(StartPolicyDraft::class)->handle($this->hr->id);
    resolve(DiscardDraft::class)->handle($draft->id);

    expect(Document::query()->count())->toBe(0);

    $restored = resolve(RestoreDraft::class)->handle($draft->id);

    expect($restored->id)->toBe($draft->id)
        ->and(Document::query()->sole()->content)->toEqual($draft->content);
    Log::shouldHaveReceived('info')->with('disclosure.draft_restored', ['document_id' => $draft->id, 'kind' => 'policy'])->once();
});

it('does nothing for a draft that is already back or was never discarded', function (): void {
    Log::spy();
    $draft = resolve(StartPolicyDraft::class)->handle($this->hr->id);

    resolve(RestoreDraft::class)->handle($draft->id);
    resolve(DiscardDraft::class)->handle($draft->id);
    resolve(RestoreDraft::class)->handle($draft->id);
    resolve(RestoreDraft::class)->handle($draft->id);

    expect(Document::query()->count())->toBe(1);
    Log::shouldHaveReceived('info')->with('disclosure.draft_restored', ['document_id' => $draft->id, 'kind' => 'policy'])->once();
});

it('does not bring a draft back over the one started after it', function (): void {
    $draft = resolve(StartPolicyDraft::class)->handle($this->hr->id);
    resolve(DiscardDraft::class)->handle($draft->id);
    $next = resolve(StartPolicyDraft::class)->handle($this->hr->id);

    expect($next->id)->not->toBe($draft->id)
        ->and(fn () => resolve(RestoreDraft::class)->handle($draft->id))->toThrow(ValidationException::class)
        ->and(Document::query()->pluck('id')->all())->toBe([$next->id]);
});

it('brings a draft back beside a draft of another kind and the published versions of its own', function (): void {
    Document::factory()->published()->policy()->create(['tenant_id' => $this->tenant->id]);
    $draft = resolve(StartPolicyDraft::class)->handle($this->hr->id);
    resolve(DiscardDraft::class)->handle($draft->id);
    resolve(StartContentDraft::class)->handle(DocumentKind::ViolenceMeasures, $this->hr->id);

    resolve(RestoreDraft::class)->handle($draft->id);

    expect(Document::query()->count())->toBe(3)
        ->and(Document::query()->onlyTrashed()->count())->toBe(0);
});

it('does not throw away the discarded draft of another company', function (): void {
    $foreign = Document::factory()->draft()->policy()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $foreign->delete();
    $draft = resolve(StartPolicyDraft::class)->handle($this->hr->id);

    resolve(DiscardDraft::class)->handle($draft->id);

    expect(Document::query()->withoutGlobalScopes()->onlyTrashed()->pluck('id')->sort()->values()->all())
        ->toBe(collect([$foreign->id, $draft->id])->sort()->values()->all());
});

it('keeps only the last discarded draft of a kind', function (): void {
    $first = resolve(StartPolicyDraft::class)->handle($this->hr->id);
    resolve(DiscardDraft::class)->handle($first->id);
    $second = resolve(StartPolicyDraft::class)->handle($this->hr->id);
    $content = resolve(StartContentDraft::class)->handle(DocumentKind::ViolenceMeasures, $this->hr->id);
    resolve(DiscardDraft::class)->handle($content->id);
    resolve(DiscardDraft::class)->handle($second->id);

    expect(Document::query()->onlyTrashed()->pluck('id')->sort()->values()->all())->toBe(collect([$second->id, $content->id])->sort()->values()->all())
        ->and(fn () => resolve(RestoreDraft::class)->handle($first->id))->toThrow(ModelNotFoundException::class);
});

it('does not restore a published version or another company\'s draft', function (): void {
    $published = Document::factory()->published()->policy()->create(['tenant_id' => $this->tenant->id]);
    $foreign = Document::factory()->draft()->policy()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $foreign->delete();

    expect(fn () => resolve(RestoreDraft::class)->handle($published->id))->toThrow(ModelNotFoundException::class)
        ->and(fn () => resolve(RestoreDraft::class)->handle($foreign->id))->toThrow(ModelNotFoundException::class)
        ->and(Document::query()->withoutGlobalScopes()->onlyTrashed()->count())->toBe(1);
});

it('offers to undo the discard in the notice, and undoes it', function (): void {
    $draft = resolve(StartPolicyDraft::class)->handle($this->hr->id);
    $policy = route('tenant.disclosure.policy', $this->tenant);

    $this->actingAs($this->hr)->from($policy)->delete(route('tenant.disclosure.policy.draft.destroy', [$this->tenant, $draft->id]))
        ->assertRedirect($policy)
        ->assertInertiaFlash('toast.message', 'Borrador descartado.')
        ->assertInertiaFlash('toast.undo', ($this->restoreUrl)($draft->id));

    $this->actingAs($this->hr)->from($policy)->post(($this->restoreUrl)($draft->id))
        ->assertRedirect($policy)
        ->assertInertiaFlash('toast.message', 'Borrador recuperado.');

    expect(Document::query()->sole()->id)->toBe($draft->id);
});

it('offers to undo the discard of a block of 5.7 too', function (): void {
    $draft = resolve(StartContentDraft::class)->handle(DocumentKind::ViolenceMeasures, $this->hr->id);

    $this->actingAs($this->hr)->delete(route('tenant.disclosure.contents.draft.destroy', [$this->tenant, 'violence_measures', $draft->id]))
        ->assertInertiaFlash('toast.undo', ($this->restoreUrl)($draft->id));
});

it('lets only who manages the disclosure undo', function (): void {
    $draft = resolve(StartPolicyDraft::class)->handle($this->hr->id);
    resolve(DiscardDraft::class)->handle($draft->id);

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->post(($this->restoreUrl)($draft->id))->assertForbidden();

    expect(Document::query()->count())->toBe(0);
});

it('does not find the discarded draft of another company: the same 404 as one that does not exist', function (): void {
    $foreign = Document::factory()->draft()->policy()->create(['tenant_id' => Tenant::factory()->create()->id]);
    $foreign->delete();

    foreach ([$foreign->id, '0194c1de-0000-7000-8000-000000000000'] as $id) {
        $this->actingAs($this->hr)->post(($this->restoreUrl)($id))->assertNotFound();
    }

    expect(Document::query()->withoutGlobalScopes()->onlyTrashed()->count())->toBe(1);
});

it('says why a draft cannot come back over a newer one', function (): void {
    $draft = resolve(StartPolicyDraft::class)->handle($this->hr->id);
    resolve(DiscardDraft::class)->handle($draft->id);
    resolve(StartPolicyDraft::class)->handle($this->hr->id);

    $this->actingAs($this->hr)->post(($this->restoreUrl)($draft->id))->assertSessionHasErrors('document');
});
