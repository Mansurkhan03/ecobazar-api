def verify_homepage(call, admin, buyer, promo):
    path = '/homepage'
    call('/admin'+path, token=buyer, expected=403)
    call('/admin'+path, 'POST', {}, buyer, 403)
    initial = admin(path)['items']
    assert len(initial) == 12
    public = lambda: call(path)['items']
    assert len(public()) == 5 and all(i['kind'] in ('news','campaign') for i in public())
    entry = dict(kind='hero', title='70% OFF', published=True)
    admin(path,'POST',entry,422)
    admin(path,'POST',dict(entry,promoId=promo['id'],target='//other.example'),422)
    entry['promoId'] = promo['id']
    row = admin(path,'POST',entry,201)
    assert public()[0]['promo']['value'] == 10 and public()[0]['title'] == 'FIRST'
    code = '/promo-codes/'+str(promo['id'])
    admin(code,'PATCH',dict(isActive=False))
    assert not any(i.get('promo') for i in public())
    admin(code,'PATCH',dict(isActive=True))
    url = path+'/'+str(row['id'])
    admin(url,'DELETE',expected=204)
    for kind in ['news','testimonial']:
        payload = dict(kind=kind,title='Sample',body='Text',rating=4)
        row = admin(path,'POST',payload,201)
        url = path+'/'+str(row['id'])
        assert len(public()) == 5
        admin(url,'PUT',dict(payload,published=True,rating=6),422)
        admin(url,'PUT',dict(payload,published=True,title='Updated'))
        assert public()[0]['title']=='Updated' and public()[0]['rating']==4
        admin(url,'DELETE',expected=204)
    assert admin(path)['items'] == initial
    print('Verified homepage moderation, published content and promotion eligibility.')
