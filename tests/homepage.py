def verify_homepage(call, admin, buyer, promo, pid):
    path = '/homepage'
    call('/admin'+path, token=buyer, expected=403)
    call('/admin'+path, 'POST', {}, buyer, 403)
    assert admin(path)['storefrontUrl']
    initial = admin(path)['items']
    assert len(initial) == 24
    public = lambda: call(path)['items']
    assert len(public()) == 17 and all(i['kind'] in ('news','campaign','gallery','slide','banner','seasonal') for i in public())
    import time
    now = int(time.time())
    media = admin('/media')['items'][0]
    mid = media['id']
    assert admin('/media/'+str(mid),'PATCH',{'inLibrary':True})['inLibrary']
    call('/admin/media',token=buyer,expected=403)
    copy = dict(uz=dict(title='Hosil',buttonText='Tanlash'),ru=dict(title='Урожай'))
    slide = dict(kind='slide', title='Harvest', mobileImageId=mid, translations=copy,
                 published=True, startsAt=now+3600, endsAt=now+7200)
    admin(path,'POST',dict(slide,endsAt=now),422)
    admin(path,'POST',dict(slide,translations=dict(de={})),422)
    item = admin(path,'POST',slide,201)
    assert item['mobileMedia']['id']==mid and len(public())==17
    assert call(path)['nextChange'] <= slide['startsAt']
    url = path+'/'+str(item['id'])
    admin(url,'PUT',dict(slide,startsAt=now-60))
    assert public()[0]['translations']==copy
    admin(url,'PUT',dict(slide,startsAt=now-60,endsAt=now-1))
    assert len(public())==17
    admin(url,'DELETE',expected=204)
    admin('/products/'+str(pid),'PATCH',dict(stock=6))
    cid = admin('/products/'+str(pid))['categoryId']
    card = dict(kind='category', title='Collection', categoryId=cid)
    row = admin(path,'POST',card,201)
    assert not call(path)['curatedCategories']
    url = path+'/'+str(row['id'])
    admin(url,'PUT',dict(card,published=True))
    assert call(path)['curatedCategories']
    admin(url,'DELETE',expected=204)
    for kind in ['featured','deal']:
        data = dict(kind=kind,title='Pick',productId=pid,published=True)
        if kind=='deal':
            data['promoId']=promo['id']
        row = admin(path,'POST',data,201)
        assert call(path)['sections'][kind][0]['id']==pid
        if kind=='deal':
            code = '/promo-codes/'+str(promo['id'])
            admin(code,'PATCH',dict(isActive=False))
            assert not call(path)['sections']['deal']
            admin(code,'PATCH',dict(isActive=True))
        admin(path+'/'+str(row['id']),'DELETE',expected=204)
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
        assert len(public()) == 17
        admin(url,'PUT',dict(payload,published=True,rating=6),422)
        admin(url,'PUT',dict(payload,published=True,title='Updated'))
        assert public()[0]['title']=='Updated' and public()[0]['rating']==4
        admin(url,'DELETE',expected=204)
    assert admin(path)['items'] == initial
    print('Verified homepage moderation, published content and promotion eligibility.')
