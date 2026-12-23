{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
@foreach (['home', 'listings', 'services', 'about', 'contact', 'submit'] as $r)<url><loc>{{ route($r) }}</loc></url>
@endforeach
@foreach ($items as $p)<url><loc>{{ $p->publicUrl() }}</loc><lastmod>{{ $p->updated_at->toAtomString() }}</lastmod></url>
@endforeach
</urlset>
