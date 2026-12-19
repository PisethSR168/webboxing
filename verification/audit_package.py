"""Read-only comparison of a phpMyAdmin dump with a We Booking installation."""
from pathlib import Path
import argparse, csv, io, json, re
p=argparse.ArgumentParser();p.add_argument('sql',type=Path);p.add_argument('--android',type=Path);a=p.parse_args()
root=Path(__file__).resolve().parents[1];dump=a.sql.read_text();report={}
tables={name:set(re.findall(r'^\s*`([^`]+)`',body,re.M)) for name,body in re.findall(r'CREATE TABLE `([^`]+)` \((.*?)^\)\s*(?:ENGINE=[^;]+)?;',dump,re.S|re.M)}
checks=[]
health=(root/'api/health.php').read_text()
for columns,table in re.findall(r'SELECT ([a-z_0-9,]+) FROM ([a-z_]+) LIMIT 0',health):
 missing=set(columns.split(','))-tables.get(table,set());checks.append({'table':table,'missing_columns':sorted(missing)})
report['schema']=checks;photos=[]
for table,kind in [('hotels','hotels'),('rooms','rooms')]:
 m=re.search(r'INSERT INTO `'+table+r'` \((.*?)\) VALUES\s*(.*?);\n',dump,re.S)
 if not m:continue
 columns=re.findall(r'`([^`]+)`',m[1])
 for line in m[2].splitlines():
  line=line.strip().rstrip(',').strip()
  if not line:continue
  row=next(csv.reader(io.StringIO(line[1:-1]),quotechar="'",escapechar='\\',skipinitialspace=True))
  data=dict(zip(columns,row));name=data.get('image','NULL')
  if name in ('NULL',''):continue
  photos.append({'table':table,'id':data['id'],'room_number':data.get('room_number'), 'path':kind+'/'+name,'exists':(root/'HotelReservationSystem/uploads'/kind/name).is_file()})
report['database_images']=photos
report['missing_unique_images']=sorted({x['path'] for x in photos if not x['exists']})
if a.android:
 service=a.android/'app/src/main/java/com/example/hotelreservationmanagementsystem/api/ApiService.java'
 routes=set(re.findall(r'@(?:GET|POST|PUT|PATCH|DELETE)\("([^"]+)"\)',service.read_text()))
 report['missing_android_api_routes']=sorted(r for r in routes if not(root/'api'/r).is_file())
report['note']='Static schema/file comparison only; no PHP or database query executed.'
print(json.dumps(report,ensure_ascii=False,indent=2))
if any(x['missing_columns'] for x in checks) or report.get('missing_android_api_routes'):raise SystemExit(1)
