"""Tiny CPU numeric fixtures only; no model/corpus, application or database."""
import unittest
import torch
from experiment import finish_amp_attempt,NumericalSafetyError


class Scheduler:
    def __init__(self):self.calls=0
    def step(self):self.calls+=1


class AMPLifecycleTests(unittest.TestCase):
    def fixture(self):
        p=torch.nn.Parameter(torch.tensor([1.]))
        optimizer=torch.optim.AdamW([p],lr=5e-6,weight_decay=.01)
        scaler=torch.amp.GradScaler('cpu')
        return p,optimizer,scaler,Scheduler()

    def test_inf_is_not_masked_optimizer_skips_and_scheduler_waits(self):
        p,opt,scaler,scheduler=self.fixture();original=p.detach().clone()
        scaler.scale((p*float('inf')).sum()).backward()
        initial=scaler.get_scale();real_step=scaler.step;observed=[]
        def check_step(optimizer):
            observed.append(bool(torch.isinf(p.grad).all()))
            return real_step(optimizer)
        scaler.step=check_step
        result=finish_amp_attempt([('numeric_fixture',p)],opt,scaler,scheduler,1.,torch)
        self.assertEqual(observed,[True]);self.assertTrue(torch.equal(original,p))
        self.assertTrue(result['optimizer_update_skipped']);self.assertFalse(result['clipping_performed'])
        self.assertEqual(result['underlying_optimizer_calls'],0)
        self.assertEqual(result['scale_after'],initial*.5);self.assertEqual(scheduler.calls,0)
        self.assertIsNone(p.grad);self.assertEqual(len(opt.state),0)

    def test_successful_finite_update_advances_scheduler_once(self):
        p,opt,scaler,scheduler=self.fixture();original=p.detach().clone()
        scaler.scale((p*2).sum()).backward()
        result=finish_amp_attempt([('numeric_fixture',p)],opt,scaler,scheduler,1.,torch)
        self.assertFalse(result['optimizer_update_skipped']);self.assertEqual(result['underlying_optimizer_calls'],1)
        self.assertEqual(scheduler.calls,1);self.assertFalse(torch.equal(original,p));self.assertIsNone(p.grad)

    def test_nan_is_fatal_without_update_or_masking(self):
        p,opt,scaler,scheduler=self.fixture();original=p.detach().clone()
        scaler.scale((p*float('nan')).sum()).backward()
        with self.assertRaises(NumericalSafetyError):finish_amp_attempt([('numeric_fixture',p)],opt,scaler,scheduler,1.,torch)
        self.assertTrue(torch.equal(original,p));self.assertTrue(bool(torch.isnan(p.grad).all()));self.assertEqual(scheduler.calls,0)

    def test_nonfinite_optimizer_state_is_fatal(self):
        p,opt,scaler,scheduler=self.fixture()
        scaler.scale((p*2).sum()).backward()
        finish_amp_attempt([('numeric_fixture',p)],opt,scaler,scheduler,1.,torch)
        opt.state[p]['exp_avg'].fill_(float('inf'))
        scaler.scale((p*2).sum()).backward()
        # Real training checks before an attempt; the helper also refuses any
        # nonfinite post-attempt state. This fixture verifies that check is live.
        with self.assertRaises(NumericalSafetyError):finish_amp_attempt([('numeric_fixture',p)],opt,scaler,scheduler,1.,torch)


if __name__=='__main__':unittest.main()
