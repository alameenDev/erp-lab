import unittest,tempfile,time,uuid,urllib.error,os,threading
from pathlib import Path
from unittest.mock import patch
import station as s

class Offline(unittest.TestCase):
    def setUp(self):
        self.temp=tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root=Path(self.temp.name)
        if os.name!='nt':
            for fn in ['protect','unprotect']:
                m=patch.object(s.protection,fn,lambda x:x)
                m.start()
                self.addCleanup(m.stop)
        self.st=s.Station(self.root)
        self.visit=dict(operation=str(uuid.uuid4()),patient_id=3,lines=[dict(id=4,result='0.00')],paid=500,method=5)
        self.profile=dict(lab_id=1,operator_id=2,expires=time.time()+86400,currency='IQD',patients=[dict(id=3,name='Synthetic',code=88)],
                methods=[dict(id=5)],tests=[dict(id=4,price=1000,unit='U',name='Example')])
        with patch.object(s,'remote',side_effect=[dict(token='example'),self.profile]):
            self.st.login(dict(url='https://example.org',email='operator',password='test'))
    def test_lost_reply_after_commit_restart_and_retry(self):
        processed={}
        calls=[]
        def api(url,path,p,token):
            calls.append(p)
            key=p['operation']
            if key not in processed:
                processed[key]=dict(operation=key,invoice_id=6,barcode='123',patient_id=3,operator_id=2,lab_id=1)
                raise TimeoutError()
            return processed[key]
        self.st.enqueue(self.visit)
        with patch.object(s,'remote',side_effect=api):
            self.assertRaises(TimeoutError,self.st.sync)
            restored=s.Station(self.root)
            self.assertEqual(restored.action('status',{})['counts'],{'pending':1})
            restored.sync()
            restored.sync()
            self.assertEqual(restored.action('status',{})['counts'],{'saved':1})
        self.assertEqual(len(calls),2)
        self.assertEqual(calls[0],calls[1])
        self.assertEqual(calls[0]['lines'][0]['result'],'0.00')
        self.assertEqual(len(processed),1)
    def test_conflict_not_replayed_automatically(self):
        self.st.enqueue(self.visit)
        with patch.object(s,'remote',side_effect=urllib.error.HTTPError('',409,'conflict',{},None)) as mock:
            self.st.sync()
            self.st.sync()
            self.assertEqual(mock.call_count,1)
        self.assertEqual(self.st.action('status',{})['counts'],{'review':1})
    def test_wrong_receipt_never_acknowledged(self):
        self.st.enqueue(self.visit)
        with patch.object(s,'remote',return_value=dict(lab_id=999)):
            self.assertRaises(ValueError,self.st.sync)
        self.assertEqual(self.st.action('status',{})['counts'],{'pending':1})
    def test_duplicate_entry_and_expiry(self):
        self.st.enqueue(self.visit)
        self.st.enqueue(self.visit)
        self.assertEqual(self.st.action('status',{})['counts'],{'pending':1})
        self.assertRaises(ValueError,self.st.enqueue,dict(self.visit,paid=501))
        self.assertRaises(ValueError,self.st.enqueue,dict(self.visit,paid=1001))
        self.st.profile['expires']=0
        self.assertRaises(ValueError,self.st.enqueue,self.visit)
    def test_windows_protection(self):
        if os.name!='nt':self.skipTest('needs Windows')
        value={'text':'private'*20000}
        blob=s.seal(value)
        self.assertNotIn(b'private',blob)
        self.assertEqual(s.unseal(blob),value)

if __name__=='__main__':unittest.main(verbosity=2)