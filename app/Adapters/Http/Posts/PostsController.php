<?php

declare(strict_types=1);

namespace App\Adapters\Http\Posts;

use App\Adapters\Http\Administration\WebsiteStatus;
use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Communication\Contracts\BlockDraft;
use App\Modules\Communication\Contracts\BlockRefusal;
use App\Modules\Communication\Contracts\BlockType;
use App\Modules\Communication\Contracts\ContentBlock;
use App\Modules\Communication\Contracts\CropRegion;
use App\Modules\Communication\Contracts\EventEndMode;
use App\Modules\Communication\Contracts\EventStartMode;
use App\Modules\Communication\Contracts\EventTiming;
use App\Modules\Communication\Contracts\FileUpload;
use App\Modules\Communication\Contracts\GalleryImage;
use App\Modules\Communication\Contracts\GalleryImageDraft;
use App\Modules\Communication\Contracts\ImagePlacement;
use App\Modules\Communication\Contracts\ImageUpload;
use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostProblem;
use App\Modules\Communication\Contracts\PostState;
use App\Modules\Communication\Contracts\PostStatus;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\Booking;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\Bookings;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Infrastructure\Settings\OptionalModules;
use App\Platform\Localisation\Regional;
use App\Platform\Publication\PublicIdentifiers;
use App\Platform\Time\Zones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as FileResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The news posts in the staff interface (FR-PUB-001 to FR-PUB-018, FR-PUB-028 to FR-PUB-033,
 * ADR-0099 items 1 to 12 and 14). Every signed-in account reads the editorial views and the posts;
 * the routes that change a post need manage news (FR-PUB-016), and only administer tenant adds,
 * changes or removes a raw HTML block (FR-PUB-026). The blocks are sent with the post in one form.
 * An event post is written from its booking and needs, besides manage news, the right to edit that
 * booking (FR-PUB-034, FR-PUB-041, item 13).
 */
final readonly class PostsController
{
    public const array VIEWS = ['home', 'published', 'finished', 'drafts', 'archive'];

    public function __construct(
        private NewsPosts $posts,
        private BookingCatalogs $catalogs,
        private CatalogNames $names,
        private Accounts $accounts,
        private People $people,
        private Regional $regional,
        private Bookings $bookings,
        private WebsiteStatus $website,
        private OptionalModules $modules,
    ) {}

    /** One editorial view by state (FR-PUB-015), the home-page preview first (FR-PUB-033). */
    public function index(Request $request): Response
    {
        $view = $request->query('view');
        $view = is_string($view) && in_array($view, self::VIEWS, true) ? $view : 'home';
        $areas = $this->areaNames();
        $home = $this->posts->home();
        $posts = $view === 'home' ? [] : array_values(array_filter($this->posts->all(), static fn (NewsPost $post): bool => match ($view) {
            'published' => $post->state === PostState::Published,
            'finished' => $post->state === PostState::Published || $post->state === PostState::Scheduled,
            'drafts' => $post->state === PostState::Draft,
            default => $post->state === PostState::Archived,
        }));

        return Inertia::render('posts/Posts', [
            'view' => $view,
            'views' => self::VIEWS,
            'posts' => array_map(fn (NewsPost $post): array => $this->row($post, $areas), $posts),
            'home' => $view !== 'home' ? null : [
                'count' => $home->count,
                'slots' => array_map(fn (int $slot): array => ['slot' => $slot, 'post' => isset($home->slots[$slot]) ? $this->row($home->slots[$slot], $areas) : null], range(1, $home->count)),
                'overview' => array_map(fn (NewsPost $post): array => $this->row($post, $areas), $home->overview),
            ],
            'canManage' => $this->manages($request),
        ]);
    }

    public function show(Request $request, int $post): Response
    {
        $record = $this->post($post);

        return Inertia::render('posts/Post', [
            'post' => $this->row($record, $this->areaNames()) + [
                'author' => $record->author,
                'createdBy' => $this->accountName($record->createdBy),
                'createdAt' => $record->createdAt->getTimestamp(),
                'changedBy' => $this->accountName($record->changedBy),
                'changedAt' => $record->changedAt->getTimestamp(),
                'imageCredit' => $record->image?->credit,
                'blocks' => array_map(fn (ContentBlock $block): array => $this->block($record->id, $block), $record->blocks),
                'event' => $this->eventOf($record),
                // The last change notice to the website (FR-PUB-060 criterion 2).
                'delivery' => $this->website->delivery(PublicIdentifiers::POST, $record->id),
            ],
            'canManage' => $this->manages($request) && ($record->event === null || $this->editable($record->event->booking, $request) !== null),
        ]);
    }

    /** The stored image of a post, for the signed-in staff (FR-PUB-004). */
    public function image(int $post): FileResponse
    {
        $file = $this->posts->image($post) ?? throw new NotFoundHttpException;

        return response($file->content, 200, [
            'Content-Type' => $file->mimeType,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** A file of one of the post's blocks; a file block's file is downloaded under its own name (FR-PUB-022). */
    public function file(int $post, int $file): FileResponse
    {
        $found = $this->posts->file($post, $file) ?? throw new NotFoundHttpException;
        $image = str_starts_with($found->mimeType, 'image/');

        return response($found->content, 200, [
            'Content-Type' => $found->mimeType,
            'Content-Disposition' => self::disposition($image, $found->name),
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form(null, $request);
    }

    public function edit(Request $request, int $post): Response
    {
        $record = $this->post($post);
        $this->mayChangeEvent($record, $request);

        return $this->form($record, $request);
    }

    /** The form of a booking's event post; a booking that has one leads to it (FR-PUB-042). */
    public function createEvent(Request $request, int $booking): Response|RedirectResponse
    {
        $record = $this->editable($booking, $request) ?? throw new AccessDeniedHttpException;
        $existing = $this->posts->eventPostOf($record->id);
        if ($existing !== null) {
            return to_route('posts.edit', $existing);
        }

        return $this->form(null, $request, $record);
    }

    public function storeEvent(Request $request, int $booking): RedirectResponse
    {
        $record = $this->editable($booking, $request) ?? throw new AccessDeniedHttpException;
        $added = $this->posts->addEventPost($record->id, $this->draft($request, false, true), SignedIn::account($request));
        if (! is_int($added)) {
            self::refuse($added);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('posts.saved')]);

        return to_route('posts.show', is_int($added) ? $added : 0);
    }

    public function store(Request $request): RedirectResponse
    {
        $added = $this->posts->add($this->draft($request, false), SignedIn::account($request));
        if (! is_int($added)) {
            self::refuse($added);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('posts.saved')]);

        return to_route('posts.show', is_int($added) ? $added : 0);
    }

    public function update(Request $request, int $post): RedirectResponse
    {
        $record = $this->post($post);
        $this->mayChangeEvent($record, $request);
        self::refuse($this->posts->change($post, $this->draft($request, true, $record->event !== null), SignedIn::account($request)));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('posts.saved')]);

        return to_route('posts.show', $post);
    }

    /** Draft or finished (FR-PUB-008); an archived post is finished again after its period was moved (FR-PUB-014). */
    public function status(Request $request, int $post): RedirectResponse
    {
        $this->mayChangeEvent($this->post($post), $request);
        $input = Validator::make($request->all(), ['status' => ['required', Rule::in([PostStatus::Draft->value, PostStatus::Finished->value])]])->validate();
        self::refuse($this->posts->setStatus($post, PostStatus::from(self::text($input['status'])), SignedIn::account($request)));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('posts.status_saved')]);

        return back();
    }

    public function duplicate(Request $request, int $post): RedirectResponse
    {
        $copy = $this->posts->duplicate($post, SignedIn::account($request)) ?? throw new NotFoundHttpException;
        Inertia::flash('toast', ['type' => 'success', 'message' => __('posts.duplicated')]);

        return to_route('posts.edit', $copy);
    }

    public function destroy(Request $request, int $post): RedirectResponse
    {
        $this->mayChangeEvent($this->post($post), $request);
        if (! $this->posts->remove($post, SignedIn::account($request))) {
            throw new NotFoundHttpException;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('posts.removed')]);

        return to_route('posts.index');
    }

    private function form(?NewsPost $post, Request $request, ?Booking $booking = null): Response
    {
        $event = $post?->event;
        $booking ??= $event === null ? null : $this->bookings->find($event->booking);
        $held = $post === null ? [] : $post->areas;
        $areas = [];
        foreach ($this->catalogs->entries(CatalogKind::PublicationArea) as $entry) {
            if ($entry->active || in_array($entry->id, $held, true)) {
                $areas[] = ['id' => $entry->id, 'name' => $this->names->of($entry), 'parent' => $entry->parent, 'active' => $entry->active];
            }
        }

        return Inertia::render('posts/PostForm', [
            'post' => $post === null ? null : [
                'id' => $post->id,
                'title' => $event === null ? $post->title : $event->title,
                'lead' => $event === null ? $post->lead : $event->lead,
                'author' => $post->author ?? '',
                'start_date' => $post->start->date,
                'start_time' => $post->start->time ?? '',
                'end_date' => $post->end->date ?? '',
                'end_time' => $post->end->time ?? '',
                'fixed_position' => $post->fixedPosition,
                'areas' => $post->areas,
                'image_credit' => $post->image->credit ?? '',
                'image' => $post->image === null ? null : ['width' => $post->image->width, 'height' => $post->image->height],
                'blocks' => array_map(fn (ContentBlock $block): array => $this->block($post->id, $block), $post->blocks),
            ],
            'event' => $booking === null ? null : $this->eventForm($booking, $event?->timing),
            'startModes' => array_map(static fn (EventStartMode $mode): string => $mode->value, EventStartMode::cases()),
            'endModes' => $this->endModes($booking, $event?->timing),
            'blockTypes' => array_map(static fn (BlockType $type): string => $type->value, array_filter(BlockType::cases(), fn (BlockType $type): bool => $type !== BlockType::RawHtml || $this->rawHtml($request))),
            'placements' => array_map(static fn (ImagePlacement $placement): string => $placement->value, ImagePlacement::cases()),
            'areas' => $areas,
            'slots' => $this->posts->slotCount(),
            'limits' => ['title' => NewsPosts::TITLE_LENGTH, 'lead' => NewsPosts::LEAD_LENGTH, 'author' => NewsPosts::AUTHOR_LENGTH, 'credit' => NewsPosts::CREDIT_LENGTH, 'label' => NewsPosts::LABEL_LENGTH, 'reference' => NewsPosts::REFERENCE_LENGTH, 'rawHtml' => NewsPosts::RAW_HTML_LENGTH, 'blocks' => NewsPosts::BLOCKS, 'gallery' => NewsPosts::GALLERY_IMAGES],
        ]);
    }

    private function draft(Request $request, bool $editing, bool $event = false): PostDraft
    {
        $input = Validator::make($request->all(), [
            'title' => ['present', 'nullable', 'string'],
            'lead' => ['present', 'nullable', 'string'],
            'author' => ['nullable', 'string'],
            'start_mode' => [$event ? 'required' : 'prohibited', Rule::enum(EventStartMode::class)],
            'end_mode' => [$event ? 'required' : 'prohibited', Rule::enum(EventEndMode::class)],
            'offset_days' => ['nullable', 'integer'],
            'start_date' => [$event ? 'nullable' : 'required', 'date_format:Y-m-d'],
            'start_time' => ['nullable', 'date_format:H:i'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'required_with:end_time'],
            'end_time' => ['nullable', 'date_format:H:i'],
            'fixed_position' => ['nullable', 'integer'],
            'areas' => ['nullable', 'array'],
            'areas.*' => ['integer'],
            'image' => ['nullable', 'file'],
            'crop' => ['nullable', 'array'],
            'crop.x' => ['required_with:crop', 'numeric', 'between:0,1'],
            'crop.y' => ['required_with:crop', 'numeric', 'between:0,1'],
            'crop.width' => ['required_with:crop', 'numeric', 'gt:0', 'max:1'],
            'crop.height' => ['required_with:crop', 'numeric', 'gt:0', 'max:1'],
            'keep_image' => ['nullable', 'boolean'],
            'image_credit' => ['nullable', 'string'],
            'blocks_sent' => ['nullable', 'boolean'],
            'blocks' => ['nullable', 'array', 'max:'.NewsPosts::BLOCKS],
            'blocks.*.type' => ['required', Rule::enum(BlockType::class)],
            'blocks.*.id' => ['nullable', 'integer'],
            'blocks.*.text' => ['nullable', 'string'],
            'blocks.*.image' => ['nullable', 'file'],
            'blocks.*.file' => ['nullable', 'file'],
            'blocks.*.crop' => ['nullable', 'array'],
            'blocks.*.crop.*' => ['numeric', 'between:0,1'],
            'blocks.*.credit' => ['nullable', 'string'],
            'blocks.*.placement' => ['nullable', Rule::enum(ImagePlacement::class)],
            'blocks.*.label' => ['nullable', 'string'],
            'blocks.*.gallery' => ['nullable', 'array', 'max:'.NewsPosts::GALLERY_IMAGES],
            'blocks.*.gallery.*.file' => ['nullable', 'integer'],
            'blocks.*.gallery.*.image' => ['nullable', 'file'],
            'blocks.*.gallery.*.crop' => ['nullable', 'array'],
            'blocks.*.gallery.*.crop.*' => ['numeric', 'between:0,1'],
            'blocks.*.gallery.*.credit' => ['nullable', 'string'],
        ])->validate();
        $startDate = self::text($input['start_date'] ?? '');
        $start = $startDate === '' ? null : PostMoment::parse($startDate, self::text($input['start_time'] ?? ''));
        $endDate = self::text($input['end_date'] ?? '');
        $end = $endDate === '' ? null : PostMoment::parse($endDate, self::text($input['end_time'] ?? ''));
        if ((! $event && $start === null) || ($startDate !== '' && $start === null) || ($endDate !== '' && $end === null)) {
            throw ValidationException::withMessages(['start_date' => __('posts.problem.end_before_start')]);
        }
        $timing = ! $event ? null : new EventTiming(
            EventStartMode::from(self::text($input['start_mode'])),
            EventEndMode::from(self::text($input['end_mode'])),
            $start,
            is_numeric($input['offset_days'] ?? null) ? (int) $input['offset_days'] : 0,
            $end,
        );
        $file = $request->file('image');
        $crop = is_array($input['crop'] ?? null) ? $input['crop'] : null;

        return new PostDraft(
            self::text($input['title']),
            self::text($input['lead']),
            self::text($input['author'] ?? ''),
            $start ?? new PostMoment('2000-01-01', null),
            $timing === null ? $end : null,
            is_numeric($input['fixed_position'] ?? null) ? (int) $input['fixed_position'] : null,
            array_values(array_map(intval(...), is_array($input['areas'] ?? null) ? array_filter($input['areas'], is_numeric(...)) : [])),
            $file instanceof UploadedFile ? new ImageUpload(
                (string) $file->getRealPath(),
                $file->getClientOriginalName(),
                $crop === null ? CropRegion::whole() : new CropRegion(self::number($crop['x'] ?? 0), self::number($crop['y'] ?? 0), self::number($crop['width'] ?? 1), self::number($crop['height'] ?? 1)),
            ) : null,
            $editing && (bool) ($input['keep_image'] ?? false),
            self::text($input['image_credit'] ?? ''),
            (bool) ($input['blocks_sent'] ?? false) || ! $editing ? $this->blocks($request, is_array($input['blocks'] ?? null) ? $input['blocks'] : []) : null,
            $this->rawHtml($request),
            $timing,
        );
    }

    /**
     * The blocks of the form in their order, with their uploads.
     *
     * @param  array<mixed>  $input
     * @return list<BlockDraft>
     */
    private function blocks(Request $request, array $input): array
    {
        $blocks = [];
        foreach (array_values($input) as $index => $block) {
            $block = is_array($block) ? $block : [];
            $gallery = [];
            foreach (array_values(is_array($block['gallery'] ?? null) ? $block['gallery'] : []) as $position => $image) {
                $image = is_array($image) ? $image : [];
                $gallery[] = new GalleryImageDraft(
                    self::text($image['credit'] ?? ''),
                    self::upload($request->file("blocks.{$index}.gallery.{$position}.image"), $image['crop'] ?? null),
                    is_numeric($image['file'] ?? null) ? (int) $image['file'] : null,
                );
            }
            $file = $request->file("blocks.{$index}.file");
            $blocks[] = new BlockDraft(
                BlockType::from(self::text($block['type'] ?? '')),
                is_numeric($block['id'] ?? null) ? (int) $block['id'] : null,
                is_scalar($block['text'] ?? null) ? (string) $block['text'] : '',
                self::upload($request->file("blocks.{$index}.image"), $block['crop'] ?? null),
                $file instanceof UploadedFile ? new FileUpload((string) $file->getRealPath(), $file->getClientOriginalName()) : null,
                self::text($block['credit'] ?? ''),
                ImagePlacement::tryFrom(self::text($block['placement'] ?? '')),
                self::text($block['label'] ?? ''),
                $gallery,
            );
        }

        return $blocks;
    }

    private static function upload(mixed $file, mixed $crop): ?ImageUpload
    {
        if (! $file instanceof UploadedFile) {
            return null;
        }
        $crop = is_array($crop) ? $crop : null;

        return new ImageUpload(
            (string) $file->getRealPath(),
            $file->getClientOriginalName(),
            $crop === null ? CropRegion::whole() : new CropRegion(self::number($crop['x'] ?? 0), self::number($crop['y'] ?? 0), self::number($crop['width'] ?? 1), self::number($crop['height'] ?? 1)),
        );
    }

    /**
     * What the post's view and form show of a block.
     *
     * @return array<string, mixed>
     */
    private function block(int $post, ContentBlock $block): array
    {
        $file = $block->file === null ? null : [
            'id' => $block->file->id,
            'name' => $block->file->name,
            'bytes' => $block->file->bytes,
            'url' => route('posts.file', [$post, $block->file->id]),
            'width' => $block->file->width,
            'height' => $block->file->height,
        ];

        return [
            'id' => $block->id,
            'type' => $block->type->value,
            'text' => $block->type === BlockType::Map ? $block->text : ($block->type === BlockType::Video ? self::videoAddress($block) : $block->text),
            'html' => in_array($block->type, [BlockType::Paragraph, BlockType::RawHtml], true) ? $block->text : null,
            'file' => $file,
            'credit' => $block->credit,
            'placement' => $block->placement?->value,
            'label' => $block->label,
            'video' => $block->video === null ? null : ['platform' => $block->video->platform, 'id' => $block->video->id],
            'map' => $block->map === null ? null : ['address' => $block->map->address, 'latitude' => $block->map->latitude, 'longitude' => $block->map->longitude],
            'gallery' => array_map(static fn (GalleryImage $image): array => [
                'file' => $image->file->id,
                'url' => route('posts.file', [$post, $image->file->id]),
                'credit' => $image->credit,
                'width' => $image->file->width,
                'height' => $image->file->height,
            ], $block->gallery),
        ];
    }

    private static function videoAddress(ContentBlock $block): ?string
    {
        return match ($block->video?->platform) {
            null => null,
            'vimeo' => 'https://vimeo.com/'.$block->video->id,
            default => 'https://www.youtube.com/watch?v='.$block->video->id,
        };
    }

    /** The header that names a downloaded file, with an ASCII fallback for older browsers. */
    private static function disposition(bool $inline, string $name): string
    {
        $name = str_replace(['/', '\\'], '_', $name === '' ? 'file' : $name);
        $fallback = str_replace('%', '_', Str::ascii($name));

        return HeaderUtils::makeDisposition($inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT, $name, $fallback === '' ? 'file' : $fallback);
    }

    private function rawHtml(Request $request): bool
    {
        return Gate::forUser($request->user())->allows(Permission::AdministerTenant->value);
    }

    /**
     * What a list of posts shows of a post (FR-PUB-015 criterion 3, FR-PUB-032 criterion 3).
     *
     * @param  array<int, string>  $areas
     * @return array<string, mixed>
     */
    private function row(NewsPost $post, array $areas): array
    {
        $zone = $this->regional->current()->timeZone;

        return [
            'id' => $post->id,
            'title' => $post->title,
            'lead' => $post->lead,
            'status' => $post->status->value,
            'state' => $post->state->value,
            'start' => ['at' => $post->startsAt->getTimestamp(), 'time' => $post->start->time !== null],
            'end' => $post->end === null ? null : ['at' => Zones::instant($post->end->date.' '.($post->end->time ?? '00:00').':00', $zone)->getTimestamp(), 'time' => $post->end->time !== null],
            'endsAt' => $post->endsAt->getTimestamp(),
            'fixedPosition' => $post->fixedPosition,
            'areas' => array_map(static fn (int $area): string => $areas[$area] ?? '', $post->areas),
            'image' => $post->image === null ? null : ['url' => route('posts.image', $post->id).'?v='.$post->image->file, 'width' => $post->image->width, 'height' => $post->image->height],
        ];
    }

    /** @return array<int, string> */
    private function areaNames(): array
    {
        $names = [];
        foreach ($this->catalogs->entries(CatalogKind::PublicationArea) as $entry) {
            $names[$entry->id] = $this->names->of($entry);
        }

        return $names;
    }

    private function post(int $post): NewsPost
    {
        return $this->posts->find($post) ?? throw new NotFoundHttpException;
    }

    /**
     * The end modes offered: the registration deadline only with the module on and a deadline on the
     * booking, or when the post already ends there (FR-REG-004 criterion 1, ADR-0104 item 4).
     *
     * @return list<string>
     */
    private function endModes(?Booking $booking, ?EventTiming $timing): array
    {
        $deadline = $booking?->registrationDeadline !== null && $this->modules->isEnabled(OptionalModules::REGISTRATION);
        $modes = array_filter(EventEndMode::cases(), static fn (EventEndMode $mode): bool => $mode !== EventEndMode::RegistrationDeadline || $deadline || $timing?->endMode === $mode);

        return array_values(array_map(static fn (EventEndMode $mode): string => $mode->value, $modes));
    }

    /**
     * The booking of an event post as the form shows it, with its stand-ins and the stored timing.
     *
     * @return array<string, mixed>
     */
    private function eventForm(Booking $booking, ?EventTiming $timing): array
    {
        $standIns = $this->posts->eventStandIns($booking->id);

        return [
            'booking' => ['id' => $booking->id, 'title' => $booking->title, 'startsAt' => $booking->startsAt->getTimestamp()],
            'standIns' => $standIns ?? ['title' => $booking->title, 'lead' => ''],
            'start_mode' => $timing->startMode->value ?? EventStartMode::Immediate->value,
            'offset_days' => $timing->offsetDays ?? 0,
            'end_mode' => $timing->endMode->value ?? EventEndMode::BookingStart->value,
            'start_date' => $timing->start->date ?? '',
            'start_time' => $timing->start->time ?? '',
            'end_date' => $timing->end->date ?? '',
            'end_time' => $timing->end->time ?? '',
        ];
    }

    /**
     * What the post's view shows of its booking (FR-PUB-034 criterion 2).
     *
     * @return array{booking: int, title: string, startsAt: int}|null
     */
    private function eventOf(NewsPost $post): ?array
    {
        $booking = $post->event === null ? null : $this->bookings->find($post->event->booking);

        return $booking === null ? null : ['booking' => $booking->id, 'title' => $booking->title, 'startsAt' => $booking->startsAt->getTimestamp()];
    }

    /** The booking, when it exists and the account may edit it and manage news (FR-PUB-041). */
    private function editable(int $booking, Request $request): ?Booking
    {
        $found = $this->bookings->find($booking);
        if ($found === null || $found->deletedAt !== null || ! $this->manages($request)) {
            return null;
        }

        return $this->bookings->access($found, SignedIn::account($request))->edit ? $found : null;
    }

    /** Refuses a change of an event post to an account that may not edit its booking (FR-PUB-041). */
    private function mayChangeEvent(NewsPost $post, Request $request): void
    {
        if ($post->event !== null && $this->editable($post->event->booking, $request) === null) {
            throw new AccessDeniedHttpException;
        }
    }

    private function manages(Request $request): bool
    {
        return Gate::forUser($request->user())->allows(Permission::ManageNews->value);
    }

    private function accountName(int $account): ?string
    {
        $person = $this->accounts->find($account)?->personId;

        return $person === null ? null : ($this->people->names([$person])[$person] ?? null)?->display();
    }

    private static function refuse(PostProblem|BlockRefusal|null $problem): void
    {
        if ($problem instanceof BlockRefusal) {
            throw ValidationException::withMessages(['blocks.'.$problem->block => __('posts.block_problem.'.$problem->problem->value, ['block' => (string) ($problem->block + 1)])]);
        }
        if ($problem === PostProblem::NotFound) {
            throw new NotFoundHttpException;
        }
        if ($problem !== null) {
            throw ValidationException::withMessages([$problem->field() => __('posts.problem.'.$problem->value)]);
        }
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }

    private static function number(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
