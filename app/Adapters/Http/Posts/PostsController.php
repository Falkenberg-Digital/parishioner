<?php

declare(strict_types=1);

namespace App\Adapters\Http\Posts;

use App\Adapters\Http\CatalogNames;
use App\Adapters\Http\SignedIn;
use App\Modules\Accounts\Contracts\Accounts;
use App\Modules\Accounts\Contracts\Permission;
use App\Modules\Communication\Contracts\CropRegion;
use App\Modules\Communication\Contracts\ImageUpload;
use App\Modules\Communication\Contracts\NewsPost;
use App\Modules\Communication\Contracts\NewsPosts;
use App\Modules\Communication\Contracts\PostDraft;
use App\Modules\Communication\Contracts\PostMoment;
use App\Modules\Communication\Contracts\PostProblem;
use App\Modules\Communication\Contracts\PostState;
use App\Modules\Communication\Contracts\PostStatus;
use App\Modules\People\Contracts\People;
use App\Modules\Scheduling\Contracts\BookingCatalogs;
use App\Modules\Scheduling\Contracts\CatalogKind;
use App\Platform\Localisation\Regional;
use App\Platform\Time\Zones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The news posts in the staff interface (FR-PUB-001 to FR-PUB-018, FR-PUB-028 to FR-PUB-033,
 * ADR-0099 items 1 to 8, 12 and 14). Every signed-in account reads the editorial views and the
 * posts; the routes that change a post need manage news (FR-PUB-016).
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
            ],
            'canManage' => $this->manages($request),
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

    public function create(): Response
    {
        return $this->form(null);
    }

    public function edit(int $post): Response
    {
        return $this->form($this->post($post));
    }

    public function store(Request $request): RedirectResponse
    {
        $added = $this->posts->add($this->draft($request, false), SignedIn::account($request));
        if ($added instanceof PostProblem) {
            self::refuse($added);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('posts.saved')]);

        return to_route('posts.show', is_int($added) ? $added : 0);
    }

    public function update(Request $request, int $post): RedirectResponse
    {
        $this->post($post);
        self::refuse($this->posts->change($post, $this->draft($request, true), SignedIn::account($request)));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('posts.saved')]);

        return to_route('posts.show', $post);
    }

    /** Draft or finished (FR-PUB-008); an archived post is finished again after its period was moved (FR-PUB-014). */
    public function status(Request $request, int $post): RedirectResponse
    {
        $this->post($post);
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
        if (! $this->posts->remove($post, SignedIn::account($request))) {
            throw new NotFoundHttpException;
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('posts.removed')]);

        return to_route('posts.index');
    }

    private function form(?NewsPost $post): Response
    {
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
                'title' => $post->title,
                'lead' => $post->lead,
                'author' => $post->author ?? '',
                'start_date' => $post->start->date,
                'start_time' => $post->start->time ?? '',
                'end_date' => $post->end->date ?? '',
                'end_time' => $post->end->time ?? '',
                'fixed_position' => $post->fixedPosition,
                'areas' => $post->areas,
                'image_credit' => $post->image->credit ?? '',
                'image' => $post->image === null ? null : ['width' => $post->image->width, 'height' => $post->image->height],
            ],
            'areas' => $areas,
            'slots' => $this->posts->slotCount(),
            'limits' => ['title' => NewsPosts::TITLE_LENGTH, 'lead' => NewsPosts::LEAD_LENGTH, 'author' => NewsPosts::AUTHOR_LENGTH, 'credit' => NewsPosts::CREDIT_LENGTH],
        ]);
    }

    private function draft(Request $request, bool $editing): PostDraft
    {
        $input = Validator::make($request->all(), [
            'title' => ['present', 'nullable', 'string'],
            'lead' => ['present', 'nullable', 'string'],
            'author' => ['nullable', 'string'],
            'start_date' => ['required', 'date_format:Y-m-d'],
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
        ])->validate();
        $start = PostMoment::parse(self::text($input['start_date']), self::text($input['start_time'] ?? ''));
        $endDate = self::text($input['end_date'] ?? '');
        $end = $endDate === '' ? null : PostMoment::parse($endDate, self::text($input['end_time'] ?? ''));
        if ($start === null || ($endDate !== '' && $end === null)) {
            throw ValidationException::withMessages(['start_date' => __('posts.problem.end_before_start')]);
        }
        $file = $request->file('image');
        $crop = is_array($input['crop'] ?? null) ? $input['crop'] : null;

        return new PostDraft(
            self::text($input['title']),
            self::text($input['lead']),
            self::text($input['author'] ?? ''),
            $start,
            $end,
            is_numeric($input['fixed_position'] ?? null) ? (int) $input['fixed_position'] : null,
            array_values(array_map(intval(...), is_array($input['areas'] ?? null) ? array_filter($input['areas'], is_numeric(...)) : [])),
            $file instanceof UploadedFile ? new ImageUpload(
                (string) $file->getRealPath(),
                $file->getClientOriginalName(),
                $crop === null ? CropRegion::whole() : new CropRegion(self::number($crop['x'] ?? 0), self::number($crop['y'] ?? 0), self::number($crop['width'] ?? 1), self::number($crop['height'] ?? 1)),
            ) : null,
            $editing && (bool) ($input['keep_image'] ?? false),
            self::text($input['image_credit'] ?? ''),
        );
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

    private function manages(Request $request): bool
    {
        return Gate::forUser($request->user())->allows(Permission::ManageNews->value);
    }

    private function accountName(int $account): ?string
    {
        $person = $this->accounts->find($account)?->personId;

        return $person === null ? null : ($this->people->names([$person])[$person] ?? null)?->display();
    }

    private static function refuse(?PostProblem $problem): void
    {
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
