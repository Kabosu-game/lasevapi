<?php

namespace App\Http\Controllers\Admin;

use App\Admin\CatalogResources;
use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Admin générique des contenus des Compagnons de Force et de LASÈV ART (voir CatalogResources). */
class CatalogAdminController extends Controller
{
    public function index(Request $request, string $resource)
    {
        $def = $this->definition($resource);
        $query = $def['model']::query();
        foreach (array_keys($def['filters'] ?? []) as $column) {
            if ($request->filled($column)) {
                $query->where($column, $request->query($column));
            }
        }
        foreach ($def['order'] ?? [['id', 'desc']] as [$column, $direction]) {
            $query->orderBy($column, $direction);
        }

        return view('admin.catalog.index', [
            'resource' => $resource,
            'def' => $def,
            'items' => $query->paginate(30)->withQueryString(),
            'tabs' => $this->tabs($def['group']),
        ]);
    }

    public function create(Request $request, string $resource)
    {
        $def = $this->definition($resource);
        $item = new $def['model']();
        foreach ($def['fields'] as [$name, , , , $options]) {
            if (array_key_exists('default', $options)) {
                $item->{$name} = $options['default'];
            }
        }
        // Formulaire ouvert depuis une liste filtrée (ex. missions d'un compagnon) : filtre pré-rempli.
        foreach (array_keys($def['filters'] ?? []) as $column) {
            if ($request->filled($column)) {
                $item->{$column} = $request->query($column);
            }
        }
        return $this->form($resource, $def, $item);
    }

    public function store(Request $request, string $resource)
    {
        $def = $this->definition($resource);
        $item = new $def['model']();
        $this->save($request, $def, $item);
        return redirect()->route('admin.catalog.index', $this->backParams($resource, $def, $item))
            ->with('success', ucfirst($def['singular']) . ' a été ajouté(e).');
    }

    public function edit(string $resource, int $id)
    {
        $def = $this->definition($resource);
        return $this->form($resource, $def, $def['model']::findOrFail($id));
    }

    public function update(Request $request, string $resource, int $id)
    {
        $def = $this->definition($resource);
        $item = $def['model']::findOrFail($id);
        $this->save($request, $def, $item);
        return redirect()->route('admin.catalog.index', $this->backParams($resource, $def, $item))
            ->with('success', 'Modifications enregistrées.');
    }

    public function destroy(string $resource, int $id)
    {
        $def = $this->definition($resource);
        $item = $def['model']::findOrFail($id);
        foreach ($def['fields'] as [$name, , $type]) {
            if (in_array($type, ['image', 'file'], true)) {
                $this->deleteFile($item->{$name});
            }
        }
        $back = $this->backParams($resource, $def, $item);
        $item->delete();
        return redirect()->route('admin.catalog.index', $back)->with('success', 'Élément supprimé.');
    }

    /** Réglages d'une section (textes d'accroche, image d'en-tête, options). */
    public function settings(string $group)
    {
        abort_unless(isset(CatalogResources::SETTINGS[$group]), 404);
        $settings = AppSetting::whereIn('key', CatalogResources::SETTINGS[$group])->get()->keyBy('key');
        return view('admin.catalog.settings', [
            'group' => $group,
            'groupDef' => CatalogResources::GROUPS[$group],
            'settings' => collect(CatalogResources::SETTINGS[$group])->map(fn ($k) => $settings->get($k))->filter(),
            'tabs' => $this->tabs($group),
        ]);
    }

    public function saveSettings(Request $request, string $group)
    {
        abort_unless(isset(CatalogResources::SETTINGS[$group]), 404);
        foreach (AppSetting::whereIn('key', CatalogResources::SETTINGS[$group])->get() as $setting) {
            $key = $setting->key;
            if ($setting->type === 'image') {
                if ($request->hasFile($key)) {
                    $request->validate([$key => 'image|max:5120']);
                    $this->deleteFile($setting->value);
                    $setting->value = $request->file($key)->store($group, 'public');
                }
            } elseif ($setting->type === 'boolean') {
                $setting->value = $request->boolean($key) ? '1' : '0';
            } elseif ($setting->type === 'number') {
                $request->validate([$key => 'required|integer|min:1|max:10']);
                $setting->value = (string) $request->integer($key);
            } else {
                $request->validate([$key => 'nullable|string|max:2000']);
                $setting->value = trim((string) $request->input($key));
            }
            $setting->save();
        }
        return back()->with('success', 'Réglages enregistrés.');
    }

    private function definition(string $resource): array
    {
        $def = CatalogResources::get($resource);
        abort_unless($def, 404);
        return $def;
    }

    private function tabs(string $group): array
    {
        $tabs = [];
        if ($group === 'art') {
            $tabs[] = ['Œuvres et modération', route('admin.art-works.index'), 'bi-images', request()->routeIs('admin.art-works.*')];
        }
        if ($group === 'fitness') {
            $tabs[] = ['Programmes et leçons', route('admin.fitness-programs.index'), 'bi-collection-play', false];
        }
        foreach (CatalogResources::forGroup($group) as $name => $def) {
            $tabs[] = [$def['title'], route('admin.catalog.index', $name), $def['icon'], request()->route('resource') === $name];
        }
        $tabs[] = ['Réglages', route('admin.catalog.settings', $group), 'bi-sliders', request()->routeIs('admin.catalog.settings')];
        return $tabs;
    }

    private function form(string $resource, array $def, Model $item)
    {
        return view('admin.catalog.form', ['resource' => $resource, 'def' => $def, 'item' => $item, 'tabs' => $this->tabs($def['group'])]);
    }

    private function save(Request $request, array $def, Model $item): void
    {
        $rules = [];
        foreach ($def['fields'] as [$name, , $type, $rule]) {
            $rules[$name] = str_replace('{id}', (string) ($item->getKey() ?? 'NULL'), $rule);
            if ($type === 'multiselect') {
                $rules[$name . '.*'] = 'integer';
            }
        }
        $data = $request->validate($rules);

        foreach ($def['fields'] as [$name, , $type, , $options]) {
            switch ($type) {
                case 'checkbox':
                    $item->{$name} = $request->boolean($name);
                    break;
                case 'image':
                case 'file':
                    if ($request->hasFile($name)) {
                        $this->deleteFile($item->{$name});
                        $item->{$name} = $request->file($name)->store($def['folder'] ?? 'catalog', 'public');
                    } elseif ($request->boolean('remove_' . $name)) {
                        $this->deleteFile($item->{$name});
                        $item->{$name} = null;
                    }
                    break;
                case 'multiselect':
                    $item->{$name} = array_values(array_map('intval', $data[$name] ?? []));
                    break;
                case 'number':
                    $value = $data[$name] ?? null;
                    $item->{$name} = $value === null || $value === '' ? ($options['default'] ?? ($name === 'sort_order' ? 0 : null)) : (int) $value;
                    break;
                default:
                    $value = $data[$name] ?? null;
                    $item->{$name} = is_string($value) ? trim($value) : $value;
            }
        }
        $item->save();
    }

    /** Retour à la liste avec les filtres d'où l'on venait (ex. missions du même compagnon). */
    private function backParams(string $resource, array $def, Model $item): array
    {
        $back = (array) request()->input('_back', []);
        return ['resource' => $resource] + array_intersect_key($back, $def['filters'] ?? []);
    }

    private function deleteFile(?string $path): void
    {
        if ($path && !str_starts_with($path, 'http') && !str_contains($path, '-defaults/')) {
            Storage::disk('public')->delete($path);
        }
    }
}
