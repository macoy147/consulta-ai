import contextlib, hashlib, io, json, unittest
from unittest.mock import patch
from PIL import Image
import worker

class ProfileTests(unittest.TestCase):
 def image(self):
  image=Image.new('RGB',(30,12),(220,180,110));image.putpixel((1,2),(160,160,160));image.putpixel((4,5),(161,161,161));return image
 def test_default_preserves_preexisting_student_pixel_bytes(self):
  source=self.image();original=source.tobytes()
  for profile in ('standard',None):
   result=worker.prepare_crops([source]) if profile is None else worker.prepare_crops([source],profile)
   self.assertEqual(result[0].size,(44,26))
   self.assertEqual(hashlib.sha256(result[0].tobytes()).hexdigest(),'fde2914f70f9c5a53d09db1e17893c98db9d4d4f1c887489d9acdf1eb21e6736')
  self.assertEqual(source.tobytes(),original)
 def test_faculty_profile_is_bounded_pixel_processing_only(self):
  source=self.image();original=source.tobytes();result=worker.prepare_crops([source],'teaching-load')[0]
  self.assertEqual(result.size,source.size);self.assertEqual(result.mode,'RGB')
  self.assertEqual(set(result.getdata()),{(0,0,0),(255,255,255)})
  self.assertEqual(result.getpixel((1,2)),(0,0,0));self.assertEqual(result.getpixel((4,5)),(255,255,255))
  self.assertEqual(source.tobytes(),original)
 def test_unknown_profile_fails_before_model_or_image_access(self):
  with patch.object(worker,'validate_model') as model:
   for profile in ('other','../teaching-load','TEACHING-LOAD',''):
    output=io.StringIO()
    with contextlib.redirect_stdout(output): status=worker.main(['--image','private.png','--model-dir','private-model','--profile',profile])
    self.assertEqual(status,2);self.assertEqual(json.loads(output.getvalue())['error']['code'],'invalid_arguments')
   model.assert_not_called()
  with self.assertRaises(worker.WorkerError):worker.prepare_crops([self.image()],'other')
 def test_cli_default_and_explicit_profiles_reach_inference_without_text_options(self):
  for profile,expected in ((None,'standard'),('standard','standard'),('teaching-load','teaching-load')):
   with patch.object(worker,'validate_model'),patch.object(worker,'load_image',return_value=self.image()),patch.object(worker,'segment',return_value=[{'bbox':[0,0,30,12],'row':0}]),patch.object(worker,'infer',return_value=('ACTUAL MODEL TEXT',[])) as infer:
    args=['--image','private.png','--model-dir','private-model']
    if profile is not None:args.extend(['--profile',profile])
    output=io.StringIO()
    with contextlib.redirect_stdout(output):status=worker.main(args)
    self.assertEqual(status,0);self.assertEqual(infer.call_args.args[-1],expected)
    self.assertEqual(json.loads(output.getvalue())['text'],'ACTUAL MODEL TEXT')

if __name__=='__main__':unittest.main()
