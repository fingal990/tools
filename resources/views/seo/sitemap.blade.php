{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    <url><loc>{{ route('home') }}</loc></url>
@foreach ($categories as $category)
    <url><loc>{{ route('categories.show', $category) }}</loc><lastmod>{{ $category->updated_at?->toAtomString() }}</lastmod></url>
@endforeach
@foreach ($products as $product)
    <url><loc>{{ route('products.show', $product) }}</loc><lastmod>{{ $product->updated_at?->toAtomString() }}</lastmod></url>
@endforeach
@foreach ($pages as $page)
    <url><loc>{{ route('pages.show', $page) }}</loc><lastmod>{{ $page->updated_at?->toAtomString() }}</lastmod></url>
@endforeach
@if ($blogPosts->isNotEmpty())
    <url><loc>{{ route('blog.index') }}</loc><lastmod>{{ $blogPosts->max('updated_at')?->toAtomString() }}</lastmod></url>
@endif
@foreach ($blogCategories as $blogCategory)
    <url><loc>{{ route('blog.category', $blogCategory) }}</loc><lastmod>{{ $blogCategory->updated_at?->toAtomString() }}</lastmod></url>
@endforeach
@foreach ($blogPosts as $blogPost)
    <url><loc>{{ route('blog.show', $blogPost) }}</loc><lastmod>{{ $blogPost->updated_at?->toAtomString() }}</lastmod></url>
@endforeach
</urlset>
