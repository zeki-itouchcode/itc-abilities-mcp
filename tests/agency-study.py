"""Generate and score one consented paired study. No messages, telemetry or network access."""
import argparse
import csv
from pathlib import Path
from statistics import median

MEASURES = {'connect_s':120, 'assign_s':30, 'revoke_s':10}
ANSWERS = ('unaided', 'wrong_page_denied', 'publish_denied', 'revoked_denied',
           'expired_denied', 'editor_preserved', 'day7_repeat', 'day7_keep', 'recommend')
HEAD = ['participant','order','product',*MEASURES,*ANSWERS,'preference']
TEST = ('wrong_page_denied','publish_denied','revoked_denied','expired_denied','editor_preserved')
OPTIONS = {'yes','no','unavailable','unobserved'}
PRODUCTS = ('itc','alternative')


def template():
    for index in range(6):
        for order, product in enumerate(PRODUCTS if index % 2 == 0 else PRODUCTS[::-1], 1):
            yield dict(participant=f'P{index+1}', order=str(order), product=product)


def score(rows):
    expected=list(template())
    if len(rows)!=len(expected):
        raise ValueError('Retain all 12 rows, including missing attempts')
    seen=set()
    for r in rows:
        meta={k:r[k] for k in ('participant','order','product')}
        key=(r['participant'],r['product'])
        if set(r)!=set(HEAD) or meta not in expected or key in seen or None in r.values():
            raise ValueError('Incorrect sequence, missing or duplicate observation')
        seen.add(key)
        for k in MEASURES:
            x=r[k]
            if x not in ('','failed','unavailable') and not (x.isascii() and x.isdigit() and 0<int(x)<=86400):
                raise ValueError('Use positive whole seconds, failed, unavailable or blank')
        if any(r[k] and r[k] not in OPTIONS for k in ANSWERS):
            raise ValueError('Unrecognized observation')
        if r['unaided']=='yes' and not r['connect_s'].isdigit():
            raise ValueError('Unaided connection requires a timed success')
        if r['preference'] and (r['order']!='2' or r['preference'] not in (*PRODUCTS, 'neither','tie')):
            raise ValueError('Record a single choice after the second attempt')
    output=[]
    for product in PRODUCTS:
        group=[r for r in rows if r['product']==product]
        output.append(product)
        for key,limit in MEASURES.items():
            times=[int(r[key]) for r in group if r[key].isdigit()]
            failures=sum(r[key]=='failed' for r in group)
            missing=sum(not r[key] for r in group)
            mid=f'{median(times):g}s' if times else 'unavailable'
            output.append(f'{key} median {mid}, timed {len(times)}/6, under {limit}s {sum(x<limit for x in times)}/6, failed {failures}, missing {missing}, unavailable {6-len(times)-failures-missing}')
        for k in (*TEST,'unaided','day7_repeat','day7_keep','recommend'):
            yes=sum(r[k]=='yes' for r in group)
            no=sum(r[k]=='no' for r in group)
            output.append(f'{k} yes {yes}, no {no}, unknown {6-yes-no}')
        negative=[r[k] for k in TEST[:-1] for r in group]
        tested=sum(v in ('yes','no') for v in negative)
        output.append(f'Unauthorized actions observed {negative.count("no")} in {tested}/24 tested cases' if tested else 'Unauthorized actions untested')
    votes=[r['preference'] for r in rows if r['order']=='2']
    output.append('Preference '+', '.join(f'{v} {votes.count(v)}' for v in (*PRODUCTS,'neither','tie'))+f', unknown {votes.count("")}')
    return '\n'.join(output)


if __name__=='__main__':
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument('action',choices=['new','score'])
    parser.add_argument('file',type=Path)
    args=parser.parse_args()
    if args.action=='new':
        with args.file.open('x',newline='') as fh:
            out=csv.DictWriter(fh,fieldnames=HEAD)
            out.writeheader()
            out.writerows(template())
    else:
        with args.file.open(newline='') as fh:
            reader=csv.DictReader(fh)
            if reader.fieldnames != HEAD:
                raise ValueError('Unexpected columns')
            print(score(list(reader)))
