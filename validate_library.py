"""Validate the public content library without accessing private systems."""
from pathlib import Path
import collections, hashlib, json, re
from urllib.parse import urlsplit
root=Path(__file__).resolve().parent
def load(p): return json.loads((root/p).read_text(encoding='utf-8'))
index=load('01_sitemap/page-index.json')
coverage=load('01_sitemap/coverage.json')
assert len(index)==coverage['records']==255
assert len({r['source_path'] for r in index})==len(index)
assert len({r['record'] for r in index})==len(index)
assert dict(collections.Counter(r['kind'] for r in index))==coverage['by_kind']
tables=0
for row in index:
    path=(root/row['record']).resolve()
    assert path.is_relative_to(root) and path.is_file()
    doc=load(row['record'])
    assert doc['source_path']==row['source_path'] and doc['source_url']==row['source_url']
    assert urlsplit(doc['source_url']).hostname=='www.yby-irrigation.com'
    assert doc['body_text'] and doc['title']
    assert set(doc['seo'])<= {'description','keywords','og:title','og:description','twitter:title','twitter:description'}
    assert 'content_html' not in doc
    tables+=len(doc['specification_tables'])
assert tables==coverage['source_tables']
cats=load('03_products/category-index.json')
products=load('03_products/product-index.json')
assert len(cats)==13 and len(products)==105
assert all(x['category_path'].rstrip('/') in {c['path'] for c in cats} for x in products)
for name,key,count in [('images','unique_images',1486),('videos','unique_videos',48)]:
    rows=load(f'08_media-library/{name}.json')
    assert len(rows)==coverage[key]==count
    assert len({x['sha256'] for x in rows})==count
    for x in rows:
        assert re.fullmatch('[a-fA-F0-9]{64}',x['sha256'])
        for u in x['source_urls']:
            p=urlsplit(u)
            assert p.scheme in ('https','http') and p.hostname in {'www.yby-irrigation.com','yby-irrigation.com','css02.v15cdn.com','img01.v15cdn.com'}
            assert not (p.query or p.fragment or p.username or p.password)
for a in load('02_design-system/source-brand-assets/index.json'):
    p=(root/a['file']).resolve()
    assert p.is_relative_to(root) and p.stat().st_size==a['bytes']
    assert hashlib.sha256(p.read_bytes()).hexdigest()==a['sha256']
print(f'PASS: {len(index)} records; {tables} tables; {len(products)} products; {len(cats)} categories; media indexes and brand hashes verified.')
