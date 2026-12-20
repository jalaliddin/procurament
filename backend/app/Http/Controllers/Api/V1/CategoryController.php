<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\Audit\ActivityLogger;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('catalog.view');
        $query = Category::query()->with('parent')->withCount(['catalogItems', 'children']);

        return CategoryResource::collection(ListQuery::paginate($query, $request, [
            'search' => ['name', 'code', 'description'],
            'filters' => ['parent_id' => 'exact', 'is_active' => 'bool'],
            'sorts' => ['name', 'code', 'created_at'],
            'default_sort' => 'name',
        ]));
    }

    public function store(CategoryRequest $request): CategoryResource
    {
        $category = Category::create($request->validated());
        $this->logger->log('category.created', $category, ['properties' => $request->validated()]);

        return new CategoryResource($category->load('parent'));
    }

    public function show(Category $category): CategoryResource
    {
        $this->authorize('catalog.view');

        return new CategoryResource($category->load('parent')->loadCount(['catalogItems', 'children']));
    }

    public function update(CategoryRequest $request, Category $category): CategoryResource
    {
        $category->update($request->validated());
        $this->logger->log('category.updated', $category, ['properties' => $request->validated()]);

        return new CategoryResource($category->load('parent'));
    }

    public function destroy(Category $category): JsonResponse
    {
        $this->authorize('catalog.manage');
        if ($category->children()->exists() || $category->catalogItems()->withTrashed()->exists()) {
            throw new BusinessRuleException(__('Kategoriyada subkategoriya yoki katalog elementlari bor. Uni nofaol qilishingiz mumkin.'));
        }
        $category->delete();
        $this->logger->log('category.deleted', $category);

        return response()->json(['message' => __('Kategoriya o‘chirildi')]);
    }
}
