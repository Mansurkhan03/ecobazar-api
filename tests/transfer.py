from secrets import token_hex
import base64
import csv
import io
import zipfile


def verify_transfer(call, admin, buyer):
    path = '/catalog/import'
    export = '/catalog/export?format='
    call('/admin'+path, 'POST', {}, buyer, 403)
    call('/admin'+export+'csv',token=buyer,expected=403)
    call('/admin/alerts','PATCH',{'topics':[]},buyer,403)
    admin('/alerts','PATCH',{'topics':['unknown']},422)
    admin('/alerts','PATCH',{'topics':['low_stock']})
    baseline=admin('/alerts')['pending']
    def submit(data):
        preview=admin(path,'POST',data)
        assert not preview['errors'] and not preview['applied'], preview
        applied=admin(path,'POST',dict(data,revision=preview['revision']))
        assert applied['applied']
        return applied
    for fmt in ['xlsx','csv']:
        data=dict(format=fmt,**admin(export+fmt+'&template=1'))
        result=submit(data)
        assert result['created']==int(fmt=='xlsx')
        assert submit(data)['updated']==1
    def download():
        file=admin(export+'csv&q=Sample&status=unpublished')['file']
        return list(csv.reader(io.StringIO(base64.b64decode(file).decode('utf-8-sig'))))
    header,row=download()
    def payload(*rows):
        stream=io.StringIO()
        csv.writer(stream).writerows([header,*rows])
        return dict(format='csv',file=base64.b64encode(stream.getvalue().encode()).decode())
    row[5]='6'
    bad=admin(path,'POST',payload(row,['BAD','Name','0','-1','USD','1','kg'],row))
    assert [x['row'] for x in bad['errors']]==[3,4]
    assert not admin(path,"POST",dict(payload(row, row),revision=bad["revision"]))["applied"]
    assert download()[1][5]=='10'
    stale=admin(path,'POST',payload(row))
    submit(payload(row))
    admin(path,'POST',dict(payload(row),revision=stale['revision']),409)
    for stock,count in [(5,1),(4,1),(6,1),(5,2)]:
        row[5]=str(stock)
        submit(payload(row))
        assert admin('/alerts')['pending']==baseline+count
    assert admin('/inventory/movements?sku=SAMPLE-001&reason=inventory_count')['total']==5
    movement=admin("/inventory/movements?sku=SAMPLE-001")["items"][0]
    for delta,count in [(2,2),(-2,3),(-1,3)]:
        admin(f"/variants/{movement['variantId']}/adjust-stock","POST",dict(quantityDelta=delta,reason="inventory_count"),200,{"Idempotency-Key":token_hex(16)})
        assert admin("/alerts")["pending"]==baseline+count
    row[1]='=Sample()'
    submit(payload(row))
    assert download()[1][1]=="'=Sample()"
    sheet=base64.b64decode(admin(export+'xlsx&q=Sample')['file'])
    with zipfile.ZipFile(io.BytesIO(sheet)) as book:
        assert b'<f>' not in book.read('xl/worksheets/sheet1.xml')
    assert submit(dict(format='xlsx',file=base64.b64encode(sheet).decode()))['updated']==1
    admin(path, 'POST', dict(format='xlsx', file='YWJj'), 422)
    tampered=io.BytesIO()
    with zipfile.ZipFile(io.BytesIO(sheet)) as book, zipfile.ZipFile(tampered,'w') as out:
        for name in book.namelist():
            content=book.read(name)
            if name.endswith('sheet1.xml'):
                content=content.replace(b'<c r="B2" t="inlineStr">',b'<c r="B2" t="inlineStr"><f>1+2</f>')
            out.writestr(name,content)
    rejected=admin(path,'POST',dict(format='xlsx',file=base64.b64encode(tampered.getvalue()).decode()))
    assert rejected['errors']==[{'row':2,'field':'name'}]
    print('Verified CSV/XLSX replay, formula handling, filters, validation, permissions, stock ledger and threshold rearming.')
