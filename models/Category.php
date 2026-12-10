<?php namespace NiaInteractive\Directory\Models;

use Model;
use Str;
use Winter\Storm\Database\Traits\Validation;
use Winter\Storm\Exception\ValidationException;

class Category extends Model
{
    use Validation;

    public $table = 'niainteractive_directory_categories';

    protected $guarded = [];

    public $rules = [
        'name'      => 'required|between:2,120',
        'slug'      => 'required|between:2,160',
        'parent_id' => 'nullable|exists:niainteractive_directory_categories,id',
    ];

    public $belongsTo = [
        'parent' => [Category::class, 'key' => 'parent_id'],
    ];

    public $hasMany = [
        'children' => [Category::class, 'key' => 'parent_id'],
    ];

    public $belongsToMany = [
        'entries' => [
            Entry::class,
            'table'    => 'niainteractive_directory_category_entry',
            'key'      => 'category_id',
            'otherKey' => 'entry_id',
            'pivot'    => ['is_primary'],
        ],
    ];

    public function beforeValidate()
    {
        if (!$this->slug && $this->name) {
            $this->slug = Str::slug($this->name);
        }

        if ($this->slug) {
            $this->slug = Str::slug($this->slug);
        }

        $this->guardSlug();
        $this->guardParent();
    }

    /**
     * `categories.slug` carries a unique index, so a second category with the
     * same name reaches the INSERT and dies on SQLSTATE[23000] — a generic error
     * page the editor cannot act on. Entry has the same check for the same reason.
     */
    protected function guardSlug()
    {
        if (!$this->slug) {
            return;
        }

        $clash = static::where('slug', $this->slug)
            ->when($this->id, function ($query) {
                $query->where('id', '!=', $this->id);
            })
            ->first();

        if ($clash) {
            throw new ValidationException([
                'slug' => 'That slug is already used by another category.',
            ]);
        }
    }

    /**
     * A category may not be its own parent, and may not sit under one of its own
     * descendants. Either turns Category::tree() into an infinite recursion, because
     * nothing else stops the walk when the tree contains a loop.
     *
     * The parent dropdown already omits both cases, but that is a form convenience and
     * not a rule: an import, a console command or any future write path can set
     * parent_id directly.
     */
    protected function guardParent()
    {
        if (!$this->parent_id || !$this->id) {
            return;
        }

        if ((int) $this->parent_id === (int) $this->id) {
            throw new ValidationException([
                'parent_id' => 'A category cannot be its own parent.',
            ]);
        }

        $descendants = array_map('intval', $this->descendantIds());

        if (in_array((int) $this->parent_id, $descendants, true)) {
            throw new ValidationException([
                'parent_id' => 'A category cannot sit under one of its own descendants.',
            ]);
        }
    }

    public function scopeRoots($query)
    {
        return $query->whereNull('parent_id');
    }

    public function getParentIdOptions()
    {
        $options = ['' => '— none —'];
        $exclude = $this->descendantIds();

        foreach (static::orderBy('name')->get() as $category) {
            if ($category->id == $this->id || in_array($category->id, $exclude)) {
                continue;
            }
            $options[$category->id] = $category->name;
        }

        return $options;
    }

    public function descendantIds()
    {
        if (!$this->id) {
            return [];
        }

        $ids  = [];
        $edge = [$this->id];

        while (!empty($edge)) {
            $children = static::whereIn('parent_id', $edge)->pluck('id')->all();
            $children = array_diff($children, $ids);
            if (empty($children)) {
                break;
            }
            $ids  = array_merge($ids, $children);
            $edge = $children;
        }

        return $ids;
    }

    /**
     * A flat list of every category with indentation, for browsing.
     */
    public static function tree($parentId = null, $depth = 0)
    {
        $out = [];

        foreach (static::where('parent_id', $parentId)->orderBy('sort_order')->orderBy('name')->get() as $category) {
            $out[] = ['category' => $category, 'depth' => $depth];
            $out = array_merge($out, static::tree($category->id, $depth + 1));
        }

        return $out;
    }
}
