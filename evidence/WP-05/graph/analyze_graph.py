import json
from pathlib import Path
root = Path(__file__).parent

def module(path):
    p = path.split('/')
    if p[0] != 'app': return p[0]
    if len(p) < 3: return 'app/_root'
    area = p[1]
    if area in {'Controllers','Models','View','Components'}:
        sub = p[2] if len(p) > 3 else '_root'
        return f'app/{area}/{sub}'
    return f'app/{area}'

edges = {}
for filename, field in [('module_edges.json','calls'), ('import_edges.json','imports')]:
    data = json.loads((root / filename).read_text(encoding='utf-8-sig'))
    for row in data['rows']:
        a,b = row[0],row[1]
        count = int(row[2])
        ma,mb = module(a),module(b)
        if ma == mb: continue
        key=(ma,mb)
        record=edges.setdefault(key, {'from':ma,'to':mb,'calls':0,'imports':0})
        record[field] += count

def file_scc(rows):
    pairs={(r[0],r[1]) for r in rows}
    nodes=sorted({x for pair in pairs for x in pair})
    adj={n:set() for n in nodes}; rev={n:set() for n in nodes}
    for a,b in pairs: adj[a].add(b); rev[b].add(a)
    seen=set(); order=[]
    def dfs1(v):
        seen.add(v)
        for w in sorted(adj[v]):
            if w not in seen: dfs1(w)
        order.append(v)
    for n in nodes:
        if n not in seen: dfs1(n)
    seen=set(); comps=[]
    def dfs2(v, comp):
        seen.add(v); comp.append(v)
        for w in sorted(rev[v]):
            if w not in seen: dfs2(w,comp)
    for n in reversed(order):
        if n not in seen:
            comp=[]; dfs2(n,comp); comps.append(sorted(comp))
    return {'file_nodes':len(nodes),'file_edge_pairs':len(pairs),'scc_count':len(comps),'cyclic_sccs':[c for c in comps if len(c)>1]}

file_graphs={}
for filename in ('module_edges.json','import_edges.json'):
    data=json.loads((root/filename).read_text(encoding='utf-8-sig'))
    file_graphs['CALLS' if filename=='module_edges.json' else 'IMPORTS']=file_scc(data['rows'])
file_graphs['CALLS+IMPORTS']=file_scc(
    json.loads((root/'module_edges.json').read_text(encoding='utf-8-sig'))['rows']+
    json.loads((root/'import_edges.json').read_text(encoding='utf-8-sig'))['rows'])
nodes=sorted({x for e in edges.values() for x in (e['from'],e['to'])})
adj={n:set() for n in nodes}; rev={n:set() for n in nodes}
for e in edges.values(): adj[e['from']].add(e['to']); rev[e['to']].add(e['from'])
# Kosaraju SCC
seen=set(); order=[]
def dfs1(v):
    seen.add(v)
    for w in sorted(adj[v]):
        if w not in seen: dfs1(w)
    order.append(v)
for n in nodes:
    if n not in seen: dfs1(n)
seen=set(); comps=[]
def dfs2(v, comp):
    seen.add(v); comp.append(v)
    for w in sorted(rev[v]):
        if w not in seen: dfs2(w,comp)
for n in reversed(order):
    if n not in seen:
        comp=[]; dfs2(n,comp); comps.append(sorted(comp))
which={n:i for i,c in enumerate(comps) for n in c}
dag={i:set() for i in range(len(comps))}
for e in edges.values():
    a,b=which[e['from']],which[e['to']]
    if a!=b: dag[a].add(b)
from functools import lru_cache
@lru_cache(None)
def depth(i): return 0 if not dag[i] else 1+max(depth(j) for j in dag[i])
fan=[]
for n in nodes:
    fan.append({'module':n,'fan_in':len(rev[n]),'fan_out':len(adj[n]),'in_modules':sorted(rev[n]),'out_modules':sorted(adj[n])})
result={
 'method':'Graph-CLI aggregated CALLS+IMPORTS whose endpoints are under app/. Module key: app/{Controllers|Models|View|Components}/<first subdirectory>; other app roots collapse to app/<area>. Self-module edges excluded. Fan counts are unique inter-module neighbors. SCC via Kosaraju; dependency depth is longest edge path in SCC-condensed DAG (dependency edge direction caller/module -> dependency).',
 'project':'D-website-WebMuaBan','indexed_at':json.loads((root/'index_status.json').read_text(encoding='utf-8-sig'))['indexed_at'],
 'raw_query_rows':{'CALLS':{'returned':json.loads((root/'module_edges.json').read_text(encoding='utf-8-sig'))['returned'],'total':json.loads((root/'module_edges.json').read_text(encoding='utf-8-sig'))['total'],'truncated':json.loads((root/'module_edges.json').read_text(encoding='utf-8-sig'))['truncated']},'IMPORTS':{'returned':json.loads((root/'import_edges.json').read_text(encoding='utf-8-sig'))['returned'],'total':json.loads((root/'import_edges.json').read_text(encoding='utf-8-sig'))['total'],'truncated':json.loads((root/'import_edges.json').read_text(encoding='utf-8-sig'))['truncated']}},
 'file_sccs':file_graphs,
 'module_count':len(nodes),'inter_module_edge_pairs':len(edges),'edges':sorted(edges.values(),key=lambda e:(e['from'],e['to'])),
 'module_fan':sorted(fan,key=lambda x:(-x['fan_out']-x['fan_in'],x['module'])),
 'scc_count':len(comps),'sccs':comps,'condensed_depth_edges':max((depth(i) for i in dag),default=0),
 'known_limitations':['CALLS/IMPORTS static graph only; dynamic PHP requires, routes, config, reflection, inline SQL, HTML/JS API calls, CSS imports/selectors and asset URLs require manual verification.','Index status reports parse_partial files and parse_unusable files; those ranges are not complete graph evidence.']
}
(root/'module_summary.json').write_text(json.dumps(result,ensure_ascii=False,indent=2)+'\n',encoding='utf-8')
print(json.dumps({'module_count':len(nodes),'edge_pairs':len(edges),'scc_count':len(comps),'condensed_depth_edges':result['condensed_depth_edges'],'cyclic_sccs':[c for c in comps if len(c)>1]},ensure_ascii=False))





