<?php

declare(strict_types=1);

namespace Tests\Adapter\Http\Posts;

use App\Adapters\Http\Administration\PublishingSettingsController;
use App\Adapters\Http\Posts\PostsController;
use App\Modules\Accounts\Contracts\Grant;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Accounts\Contracts\Permissions;
use App\Modules\Accounts\Infrastructure\Account;
use App\Modules\Communication\Contracts\MapLocation;
use App\Modules\Communication\Contracts\MapLookup;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostStatus;
use App\Modules\Communication\Contracts\VideoLookup;
use App\Modules\Communication\Contracts\VideoReference;
use App\Modules\Scheduling\Contracts\AreaLayer;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Platform\Time\Clock;
use App\Platform\Time\FrozenClock;
use DateTimeImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Support\Factories\AccountFactory;
use Tests\Support\Requirement;
use Tests\Support\SampleFiles;
use Tests\Support\TenantDatabases;
use Tests\TestCase;

/** The news posts in the staff interface: the editorial views, the editor and who may use it (ADR-0099 items 5 to 8). */
#[CoversClass(PostsController::class)]
#[CoversClass(PublishingSettingsController::class)]
final class PostsTest extends TestCase
{
    use TenantDatabases;

    private int $area;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->app->instance(Clock::class, new FrozenClock(new DateTimeImmutable('2027-05-03 08:00:00 UTC')));
        $area = $this->app->make(BookingCatalogs::class)->addArea('Pfarrei', AreaLayer::Website, null);
        self::assertIsInt($area);
        $this->area = $area;
    }

    protected function tearDown(): void
    {
        SampleFiles::clean();
        parent::tearDown();
    }

    /** @param list<Permission> $permissions */
    private function account(array $permissions = []): Account
    {
        $account = AccountFactory::new()->withTwoFactor()->create();
        $this->app->make(Permissions::class)->replace($account->id, array_map(static fn (Permission $permission): Grant => new Grant($permission), $permissions));

        return $account;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return ['title' => 'Pfarreifest', 'lead' => 'Alle sind eingeladen.', 'author' => '', 'start_date' => '2027-05-01', 'start_time' => '', 'end_date' => '', 'end_time' => '', 'areas' => [$this->area], ...$changes];
    }

    private function last(): int
    {
        $all = $this->app->make(NewsPosts::class)->all();

        return $all[0]->id;
    }

    #[Requirement('FR-PUB-016')]
    #[Requirement('NFR-SEC-015')]
    public function test_every_account_reads_the_posts_and_only_manage_news_changes_them(): void
    {
        $this->actingAs($this->account([Permission::ManageNews]));
        $this->post(route('posts.store'), $this->form())->assertSessionHasNoErrors();
        $id = $this->last();

        $this->actingAs($this->account());
        $this->get(route('posts.index', ['view' => 'drafts']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('posts/Posts')->where('canManage', false)->has('posts', 1)->where('posts.0.title', 'Pfarreifest'));
        $this->get(route('posts.show', $id))->assertOk()->assertInertia(fn (Assert $page) => $page->where('post.state', 'draft'));
        $this->get(route('posts.create'))->assertForbidden();
        $this->get(route('posts.edit', $id))->assertForbidden();
        $this->post(route('posts.store'), $this->form())->assertForbidden();
        $this->put(route('posts.update', $id), $this->form(['title' => 'Anders']))->assertForbidden();
        $this->put(route('posts.status', $id), ['status' => 'finished'])->assertForbidden();
        $this->post(route('posts.duplicate', $id))->assertForbidden();
        $this->delete(route('posts.destroy', $id))->assertForbidden();
        self::assertSame(PostStatus::Draft, $this->app->make(NewsPosts::class)->find($id)?->status);
    }

    #[Requirement('FR-PUB-001')]
    #[Requirement('FR-PUB-002')]
    #[Requirement('FR-PUB-003')]
    #[Requirement('FR-PUB-012')]
    #[Requirement('FR-PUB-015')]
    public function test_an_editor_writes_a_post_with_a_cropped_image_finishes_it_and_finds_it_in_each_view(): void
    {
        $this->actingAs($this->account([Permission::ManageNews]));
        $this->get(route('posts.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('posts/PostForm')->where('post', null)->where('slots', NewsPosts::DEFAULT_SLOTS)->where('areas.0.name', 'Pfarrei'));

        $image = new UploadedFile(SampleFiles::image('png', 300, 100), 'fest.png', null, null, true);
        $this->post(route('posts.store'), $this->form(['image' => $image, 'crop' => ['x' => 0, 'y' => 0, 'width' => 0.5, 'height' => 1]]))
            ->assertSessionHasErrors(['image_credit' => __('posts.problem.credit_missing')]);
        $this->post(route('posts.store'), $this->form(['title' => '', 'image_credit' => 'Foto']))->assertSessionHasErrors(['title' => __('posts.problem.title_missing')]);
        $this->post(route('posts.store'), $this->form(['end_date' => '2027-04-01']))->assertSessionHasErrors(['end_date' => __('posts.problem.end_before_start')]);
        $this->post(route('posts.store'), $this->form(['fixed_position' => 7]))->assertSessionHasErrors(['fixed_position' => __('posts.problem.position_above_slots')]);

        $image = new UploadedFile(SampleFiles::image('png', 300, 100), 'fest.png', null, null, true);
        $this->post(route('posts.store'), $this->form(['image' => $image, 'crop' => ['x' => 0, 'y' => 0, 'width' => 0.5, 'height' => 1], 'image_credit' => 'Foto: Pfarrei', 'start_date' => '2027-05-10', 'start_time' => '18:00']))
            ->assertSessionHasNoErrors()->assertInertiaFlash('toast.message', __('posts.saved'));
        $id = $this->last();
        $this->get(route('posts.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('post.image.width', 150)->where('post.image.height', 100)->where('post.imageCredit', 'Foto: Pfarrei')
            ->where('post.areas', ['Pfarrei'])->where('post.start.time', true)->where('canManage', true));
        $this->get(route('posts.image', $id))->assertOk()->assertHeader('Content-Type', 'image/png');

        $this->put(route('posts.status', $id), ['status' => 'finished'])->assertSessionHasNoErrors();
        $this->get(route('posts.show', $id))->assertInertia(fn (Assert $page) => $page->where('post.state', 'scheduled'));
        $this->get(route('posts.index', ['view' => 'finished']))->assertInertia(fn (Assert $page) => $page->has('posts', 1)->where('posts.0.state', 'scheduled'));
        $this->get(route('posts.index', ['view' => 'published']))->assertInertia(fn (Assert $page) => $page->has('posts', 0));
        $this->get(route('posts.index', ['view' => 'drafts']))->assertInertia(fn (Assert $page) => $page->has('posts', 0));
        $this->get(route('posts.index'))->assertInertia(fn (Assert $page) => $page->where('view', 'home')->has('home.slots', NewsPosts::DEFAULT_SLOTS)->where('home.slots.0.post', null));

        // Kept image, new values; then a duplicate opens in the editor and the original is removed.
        $this->put(route('posts.update', $id), $this->form(['keep_image' => '1', 'image_credit' => 'Bild', 'start_date' => '2027-05-01']))->assertSessionHasNoErrors();
        $this->get(route('posts.edit', $id))->assertInertia(fn (Assert $page) => $page->where('post.image_credit', 'Bild')->where('post.image.width', 150));
        $this->get(route('posts.index', ['view' => 'published']))->assertInertia(fn (Assert $page) => $page->has('posts', 1));
        $this->get(route('posts.index'))->assertInertia(fn (Assert $page) => $page->where('home.slots.0.post.id', $id));
        $this->post(route('posts.duplicate', $id))->assertRedirect(route('posts.edit', $id + 1));
        $this->delete(route('posts.destroy', $id))->assertRedirect(route('posts.index'));
        $this->get(route('posts.show', $id))->assertNotFound();
        $this->get(route('posts.image', $id))->assertNotFound();
    }

    #[Requirement('FR-PUB-014')]
    public function test_finishing_a_post_whose_period_ended_is_refused_until_the_period_is_moved(): void
    {
        $this->actingAs($this->account([Permission::ManageNews]));
        $this->post(route('posts.store'), $this->form(['start_date' => '2027-04-01', 'end_date' => '2027-04-30']))->assertSessionHasNoErrors();
        $id = $this->last();
        $this->put(route('posts.status', $id), ['status' => 'finished'])->assertSessionHasErrors(['status' => __('posts.problem.period_ended')]);
        $this->put(route('posts.status', $id), ['status' => 'archived'])->assertSessionHasErrors('status');
    }

    #[Requirement('FR-ADM-027')]
    #[Requirement('FR-PUB-029')]
    public function test_an_administrator_sets_the_slot_count_and_a_count_below_a_fixed_position_names_the_post(): void
    {
        $this->actingAs($this->account([Permission::ManageNews]));
        $this->post(route('posts.store'), $this->form(['fixed_position' => 5]))->assertSessionHasNoErrors();
        $this->put(route('admin.settings.home-slots'), ['home_slots' => 3])->assertForbidden();

        $this->actingAs($this->account([Permission::AdministerTenant]));
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('publishing.homeSlots', 6));
        $this->put(route('admin.settings.home-slots'), ['home_slots' => 25])->assertSessionHasErrors('home_slots');
        $this->put(route('admin.settings.home-slots'), ['home_slots' => 3])
            ->assertSessionHasErrors(['home_slots' => __('admin.publishing.slots_held', ['posts' => '«Pfarreifest» (5)'])]);
        $this->put(route('admin.settings.home-slots'), ['home_slots' => 8])->assertSessionHasNoErrors()->assertRedirect(route('admin.settings.edit'));
        $this->get(route('admin.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('publishing.homeSlots', 8));
    }

    #[Requirement('FR-PUB-019')]
    #[Requirement('FR-PUB-022')]
    #[Requirement('FR-PUB-023')]
    #[Requirement('FR-PUB-027')]
    public function test_the_blocks_are_saved_with_the_post_in_one_form_and_a_refusal_names_the_block(): void
    {
        $this->app->instance(VideoLookup::class, new class implements VideoLookup
        {
            public function resolve(string $reference): ?VideoReference
            {
                return $reference === 'dQw4w9WgXcQ' ? new VideoReference('youtube', $reference) : null;
            }
        });
        $this->app->instance(MapLookup::class, new class implements MapLookup
        {
            public function resolve(string $address): ?MapLocation
            {
                return new MapLocation('Kirchweg 1, 5600 Lenzburg', 47.3877, 8.1802);
            }
        });
        $this->actingAs($this->account([Permission::ManageNews]));
        $this->get(route('posts.create'))->assertInertia(fn (Assert $page) => $page
            ->where('blockTypes', ['paragraph', 'image', 'file', 'video', 'map', 'gallery'])->where('placements', ['large', 'inline']));

        $this->post(route('posts.store'), $this->form(['blocks' => [
            ['type' => 'paragraph', 'text' => '<p>Hallo</p>'],
            ['type' => 'video', 'text' => 'unbekannt'],
        ]]))->assertSessionHasErrors(['blocks.1' => __('posts.block_problem.video_not_found', ['block' => '2'])]);

        $this->post(route('posts.store'), $this->form(['blocks' => [
            ['type' => 'file', 'file' => UploadedFile::fake()->createWithContent('Programm.pdf', (string) file_get_contents(SampleFiles::pdf())), 'label' => ''],
            ['type' => 'video', 'text' => 'dQw4w9WgXcQ'],
            ['type' => 'gallery', 'gallery' => [['image' => UploadedFile::fake()->createWithContent('a.png', (string) file_get_contents(SampleFiles::image('png', 8, 4))), 'crop' => ['x' => 0, 'y' => 0, 'width' => 0.5, 'height' => 1], 'credit' => 'Foto A']]],
            ['type' => 'map', 'text' => 'Kirchweg 1, Lenzburg'],
        ]]))->assertSessionHasNoErrors();
        $id = $this->last();
        $post = $this->app->make(NewsPosts::class)->find($id);
        self::assertNotNull($post);
        self::assertSame(['file', 'video', 'gallery', 'map'], array_map(static fn ($block): string => $block->type->value, $post->blocks));
        self::assertSame(4, $post->blocks[2]->gallery[0]->file->width, 'The gallery image is cropped as chosen.');

        $file = $post->blocks[0]->file;
        self::assertNotNull($file);
        $this->get(route('posts.file', [$id, $file->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=Programm.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('posts.file', [$id, 999]))->assertNotFound();
        $this->get(route('posts.show', $id))->assertInertia(fn (Assert $page) => $page
            ->where('post.blocks.0.file.name', 'Programm.pdf')
            ->where('post.blocks.1.text', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ')
            ->where('post.blocks.3.map.address', 'Kirchweg 1, 5600 Lenzburg')
            ->where('post.blocks.3.text', 'Kirchweg 1, Lenzburg'));

        // A saved form sends its blocks again; a form that sends none keeps them only when it says so.
        $video = $post->blocks[1]->id;
        $this->put(route('posts.update', $id), $this->form(['blocks_sent' => '1', 'blocks' => [['type' => 'video', 'id' => $video, 'text' => 'dQw4w9WgXcQ']]]))->assertSessionHasNoErrors();
        self::assertCount(1, $this->app->make(NewsPosts::class)->find($id)->blocks ?? []);
        $this->put(route('posts.update', $id), $this->form())->assertSessionHasNoErrors();
        self::assertCount(1, $this->app->make(NewsPosts::class)->find($id)->blocks ?? []);
        $this->put(route('posts.update', $id), $this->form(['blocks_sent' => '1']))->assertSessionHasNoErrors();
        self::assertSame([], $this->app->make(NewsPosts::class)->find($id)->blocks ?? null);
    }

    #[Requirement('FR-PUB-026')]
    #[Requirement('NFR-SEC-028')]
    public function test_only_an_administrator_is_offered_and_may_send_raw_html(): void
    {
        $this->actingAs($this->account([Permission::ManageNews]));
        $this->post(route('posts.store'), $this->form(['blocks' => [['type' => 'raw_html', 'text' => '<p>x</p>']]]))
            ->assertSessionHasErrors(['blocks.0' => __('posts.block_problem.raw_html_not_allowed', ['block' => '1'])]);
        self::assertSame([], $this->app->make(NewsPosts::class)->all());

        $this->actingAs($this->account([Permission::ManageNews, Permission::AdministerTenant]));
        $this->get(route('posts.create'))->assertInertia(fn (Assert $page) => $page->where('blockTypes.6', 'raw_html'));
        $this->post(route('posts.store'), $this->form(['blocks' => [['type' => 'raw_html', 'text' => '<p onclick="x()">x</p><script>y()</script>']]]))->assertSessionHasNoErrors();
        $this->get(route('posts.show', $this->last()))->assertInertia(fn (Assert $page) => $page->where('post.blocks.0.html', '<p>x</p>'));
    }
}
