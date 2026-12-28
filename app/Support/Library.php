<?php

namespace App\Support;

use App\Models\KnowledgeFolder;
use App\Models\KnowledgeItem;
use App\Models\KnowledgeRule;
use App\Models\KnowledgeVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Who may do what in the Knowledge Base, and how entries are saved.
 *
 * The closest rule decides: the entry itself, then its folder, then each folder above it, then the whole library,
 * then what the person's role says. At the same place a rule for the person goes before one for their role.
 * A restricted folder stops the search: without a rule there or below, it is closed.
 */
class Library
{
    public const ACTIONS = ['view', 'download', 'upload', 'edit', 'delete'];

    /** @var Collection<int, KnowledgeFolder> */
    public Collection $folders;

    private array $folderRules = [];

    private array $itemRules = [];

    private array $known = [];

    private array $base;

    private bool $super;

    public function __construct(private ?User $user, ?Collection $folders = null)
    {
        $this->super = (bool) $user?->isSuper();
        $this->folders = $folders ?? KnowledgeFolder::orderBy('position')->orderBy('name')->get()->keyBy('id');
        $this->base = array_values(array_filter(self::ACTIONS, fn ($a) => $user?->allowed("knowledge.$a")));
        if (in_array('view', $this->base) && ! $this->super) {
            // Rules for the role first, so a rule for the person replaces it
            foreach (KnowledgeRule::where('user_id', $user->id)->when($user->role_id, fn ($q) => $q->orWhere('role_id', $user->role_id))->orderByRaw('user_id is not null')->orderBy('id')->get() as $rule) {
                $rule->item_id ? $this->itemRules[$rule->item_id] = $rule->actions : $this->folderRules[$rule->folder_id ?? 0] = $rule->actions;
            }
        }
    }

    /** What a role may do, for the overview on the access page. */
    public static function forRole(\App\Models\Role $role, Collection $folders): self
    {
        $library = new self(null, $folders);
        $library->super = (bool) $role->is_super;
        $library->base = array_values(array_filter(self::ACTIONS, fn ($a) => in_array("knowledge.$a", $role->permissions ?? [])));
        foreach (in_array('view', $library->base) ? KnowledgeRule::where('role_id', $role->id)->get() : [] as $rule) {
            $rule->item_id ? $library->itemRules[$rule->item_id] = $rule->actions : $library->folderRules[$rule->folder_id ?? 0] = $rule->actions;
        }

        return $library;
    }

    /** @return array<int, string> */
    public function inFolder(?int $id): array
    {
        if ($this->super) {
            return self::ACTIONS;
        }
        if (isset($this->known[$id ?? 0])) {
            return $this->known[$id ?? 0];
        }
        $folder = $id ? $this->folders[$id] ?? null : null;
        $found = $this->folderRules[$id ?? 0] ?? match (true) {
            $id === null        => $this->base,
            $folder === null    => [],
            $folder->restricted => [],
            default             => $this->inFolder($folder->parent_id),
        };

        return $this->known[$id ?? 0] = in_array('view', $found) ? $found : [];
    }

    /** @return array<int, string> */
    public function onItem(KnowledgeItem $item): array
    {
        $found = $this->super ? self::ACTIONS : $this->itemRules[$item->id] ?? $this->inFolder($item->folder_id);

        return in_array('view', $found) ? $found : [];
    }

    public function can(string $action, KnowledgeItem|KnowledgeFolder|null $on = null): bool
    {
        if ($on instanceof KnowledgeItem) {
            $may = $this->onItem($on);

            // People who may only add keep working on their own draft until it becomes official
            return in_array($action, $may) || ($action === 'edit' && in_array('upload', $may) && $on->status === 'draft' && $on->created_by === $this->user?->id && $on->created_by !== null);
        }

        return in_array($action, $this->inFolder($on?->id));
    }

    /** @return array<int, int> folders where this action is allowed */
    public function foldersFor(string $action): array
    {
        return $this->folders->keys()->filter(fn ($id) => in_array($action, $this->inFolder($id)))->values()->all();
    }

    /** Only entries this person may see. Drafts are for their writer and for people who may edit them. */
    public function limit(Builder $query): Builder
    {
        if ($this->super) {
            return $query;
        }
        if (! $this->user?->allowed('knowledge.view')) {
            return $query->whereRaw('1 = 0');
        }
        $with = fn (string $action) => array_keys(array_filter($this->itemRules, fn ($a) => in_array('view', $a) && in_array($action, $a)));
        $reach = fn (string $action) => fn ($q) => $q->where(fn ($w) => $w->whereIn('folder_id', $this->foldersFor($action))->whereNotIn('id', array_keys($this->itemRules)))->orWhereIn('id', $with($action));

        return $query->where($reach('view'))->where(fn ($q) => $q->where('status', '!=', 'draft')->orWhere('created_by', $this->user->id)->orWhere('owner_id', $this->user->id)->orWhere($reach('edit')));
    }

    /** Folders to show inside this one. A folder whose parent is hidden moves up, so it can still be reached. */
    public function inside(?int $parent): Collection
    {
        $open = array_flip($this->foldersFor('view'));
        $home = function ($folder) use ($open) {
            for ($up = $folder->parent_id; $up && ! isset($open[$up]); $up = $this->folders[$up]->parent_id);

            return $up;
        };

        return $this->folders->filter(fn ($f) => isset($open[$f->id]) && $home($f) === $parent)->values();
    }

    /** @return array<int, KnowledgeFolder> from the top down to this folder, only what may be seen */
    public function trail(?KnowledgeFolder $folder): array
    {
        $trail = [];
        for ($f = $folder; $f; $f = $this->folders[$f->parent_id] ?? null) {
            $this->can('view', $f) && array_unshift($trail, $f);
        }

        return $trail;
    }

    /** @return array<int, string> id => "Brand Identity / Logos" */
    public function paths(string $action): array
    {
        $paths = [];
        foreach ($this->foldersFor($action) as $id) {
            $paths[$id] = implode(' / ', array_map(fn ($f) => $f->name, $this->trail($this->folders[$id])));
        }
        asort($paths, SORT_NATURAL | SORT_FLAG_CASE);

        return $paths;
    }

    /** Saves an entry. A changed text, link, colour or file becomes a new version. */
    public static function save(KnowledgeItem $item, array $data, ?UploadedFile $file = null, ?string $note = null): KnowledgeItem
    {
        $path = null;
        try {
            return DB::transaction(function () use ($item, $data, $file, $note, &$path) {
                $was = $item->status;
                $item->fill($data);
                $item->updated_by = auth()->id();
                $new = ! $item->exists;
                $changed = $new || $file || $item->isDirty(KnowledgeVersion::CONTENT);
                if ($new) {
                    $item->created_by = auth()->id();
                } elseif ($changed) {
                    $item->version++;
                }
                if ($item->status === 'official' && ($changed || $was !== 'official')) {
                    $item->published_at = now();
                }
                $item->save();
                if ($changed) {
                    $stored = $new ? [] : ($item->current?->only(['path', 'file_name', 'mime', 'size']) ?? []);
                    if ($file) {
                        $path = $file->storeAs('knowledge', Str::random(40).'.'.strtolower($file->getClientOriginalExtension()), 'local') ?: throw new \RuntimeException('The file could not be stored.');
                        $stored = ['path' => $path, 'file_name' => Str::limit($file->getClientOriginalName(), 200, ''), 'mime' => $file->getMimeType(), 'size' => $file->getSize()];
                    }
                    $version = $item->versions()->create($item->only(KnowledgeVersion::CONTENT) + $stored + ['version' => $item->version, 'note' => $note, 'user_id' => auth()->id()]);
                    $item->forceFill(['version_id' => $version->id])->saveQuietly();
                    $item->unsetRelation('current');
                }

                return $item;
            });
        } catch (\Throwable $e) {
            $path && Storage::disk('local')->delete($path);
            throw $e;
        }
    }

    /** Brings an earlier version back as the newest one, so nothing in between is lost. */
    public static function restore(KnowledgeItem $item, KnowledgeVersion $old): void
    {
        DB::transaction(function () use ($item, $old) {
            $item->fill($old->only(KnowledgeVersion::CONTENT));
            $item->version++;
            $item->updated_by = auth()->id();
            $item->status === 'official' && $item->published_at = now();
            $item->save();
            $version = $item->versions()->create($old->only([...KnowledgeVersion::CONTENT, 'path', 'file_name', 'mime', 'size']) + ['version' => $item->version, 'note' => "Version $old->version brought back", 'user_id' => auth()->id()]);
            $item->forceFill(['version_id' => $version->id])->saveQuietly();
        });
    }

    /** ",logo,web design," */
    public static function tags(?string $text): ?string
    {
        $tags = collect(explode(',', (string) $text))->map(fn ($t) => Str::limit(Str::lower(Str::squish($t)), 30, ''))->filter()->unique()->take(12);

        return $tags->isEmpty() ? null : ','.$tags->implode(',').',';
    }

    /** The largest upload in megabytes this server takes. */
    public static function maxMb(): int
    {
        $mb = fn ($v) => ($n = (float) $v) <= 0 ? PHP_INT_MAX : $n * (['g' => 1024, 'm' => 1, 'k' => 1 / 1024][strtolower(substr(trim($v), -1))] ?? 1 / 1048576);

        return max(1, (int) floor(min(config('knowledge.max_mb'), $mb(ini_get('upload_max_filesize')), $mb(ini_get('post_max_size')))));
    }

    /** Names the secret found in a text, or null. Passwords and keys belong in a password manager. */
    public static function secretIn(?string $text): ?string
    {
        foreach ([
            'a private key' => '/-----BEGIN [A-Z ]*PRIVATE KEY-----/',
            'an API key' => '/\b(AKIA[0-9A-Z]{16}|AIza[0-9A-Za-z_\-]{35}|sk-[A-Za-z0-9_\-]{20,}|[sr]k_live_[0-9A-Za-z]{16,}|gh[pousr]_[A-Za-z0-9]{36,}|github_pat_\w{40,}|xox[abprs]-[A-Za-z0-9\-]{10,}|EAA[A-Za-z0-9]{60,})/',
            'a password or secret' => '/^\s*(?:export\s+)?[A-Z][A-Z0-9_]*(?:PASSWORD|SECRET|TOKEN|API_KEY|APP_KEY|PRIVATE_KEY)[ \t]*=[ \t]*["\']?(?!["\']?\s*$|null\b|your|example|change|secret\b|password\b|x{3,}|\*|<|\$|\.{2,}|\[|\{)[^\s"\']{6,}/im',
            'a login with a password' => '~\b[a-z][a-z0-9+]*://[^\s:/@]+:(?!password@|pass@|secret@|\*|<|\$|\{|x{3,})[^\s@/]{4,}@~i',
        ] as $name => $pattern) {
            if ($text !== null && preg_match($pattern, $text)) {
                return $name;
            }
        }

        return null;
    }
}
