"""Read-only FT-1 loading audit plus fictional unlabeled sentinel checks."""
import gc
import hashlib
import json
from pathlib import Path
import sys

HERE=Path(__file__).resolve().parent
WORKSPACE=HERE.parents[3]
sys.path.insert(0,str(HERE.parent/'ft-1'))
import core
import train

OUT=WORKSPACE/'.tmp/priority-model-v2/ft-2/forensic'


def digest_tensor(tensor):
    return hashlib.sha256(tensor.detach().cpu().contiguous().numpy().tobytes()).hexdigest()


def checks(model,saved,torch):
    actual=model.state_dict()
    result=[]
    for name,tensor in saved.items():
        runtime_name=name.replace('.lora_A.weight','.lora_A.default.weight').replace('.lora_B.weight','.lora_B.default.weight')
        if '.classifier.' in name:
            runtime_name=name.replace('.classifier.','.classifier.modules_to_save.default.')
        if runtime_name not in actual:
            raise RuntimeError('Expected runtime parameter missing: '+runtime_name)
        value=actual[runtime_name].detach().cpu()
        result.append({'checkpoint_key':name,'runtime_key':runtime_name,'exact_match':torch.equal(tensor,value),
            'max_absolute_difference':(tensor-value).abs().max().item(),'saved_sha256':digest_tensor(tensor),
            'runtime_sha256':digest_tensor(value)})
    return result


def model_status(model):
    return {'type':type(model).__name__,'active_adapters':model.active_adapters,
        'id2label':model.config.id2label,'label2id':model.config.label2id,
        'layers':[{'name':name,'type':type(layer).__name__,'disable_adapters':getattr(layer,'disable_adapters',None),
                  'active_adapters':getattr(layer,'active_adapters',None),'merged_adapters':getattr(layer,'merged_adapters',None)}
                 for name,layer in model.named_modules() if hasattr(layer,'lora_A') or 'classifier'==name.split('.')[-1]]}


def main():
    if OUT.exists():raise RuntimeError('Forensic evidence already exists; inspect rather than overwrite.')
    plan,public=train.load_plan()
    selected=core.json_read(core.ROOT/'selected-model.json')['selected']
    assert selected['variant']=='C' and selected['epoch']==1
    checkpoint=core.ROOT/selected['checkpoint']
    assert train.checkpoint_hashes(checkpoint)==selected['checkpoint_hashes']
    historical=core.json_read(core.ROOT/'preservation-before.json')
    for name,sha in historical.items():assert core.sha_file(WORKSPACE/name)==sha,name
    snapshot={str(p.relative_to(WORKSPACE)):core.sha_file(p) for p in core.ROOT.rglob('*') if p.is_file()}
    snapshot.update({str(p.relative_to(WORKSPACE)):core.sha_file(p) for p in (HERE.parent/'ft-1').rglob('*') if p.is_file()})
    OUT.mkdir(parents=True)
    core.write_json(OUT/'FT1-preservation-before.json',snapshot,exclusive=True)
    from safetensors.torch import load_file
    from transformers import AutoModelForSequenceClassification, AutoTokenizer
    from peft import PeftModel
    torch,device=train.runtime()
    saved=load_file(str(checkpoint/'adapter_model.safetensors'),device='cpu')
    tok=train.tokenizer()
    checkpoint_tok=AutoTokenizer.from_pretrained(str(checkpoint),local_files_only=True,token=False,use_fast=True)
    sentinels=['[FICTIONAL IMPLEMENTATION SENTINEL] Please explain the purple graph-paper convention.',
               '[FICTIONAL IMPLEMENTATION SENTINEL] A toy robot sorts triangular counters.',
               '[FICTIONAL IMPLEMENTATION SENTINEL] Alpha beta gamma 314159.']
    inputs=tok(sentinels,max_length=256,truncation=True,padding=True,return_tensors='pt')
    assert inputs['input_ids'].equal(checkpoint_tok(sentinels,max_length=256,truncation=True,padding=True,return_tensors='pt')['input_ids'])
    inputs={k:v.to(device) for k,v in inputs.items()}
    results={}
    for route in ('historical_fresh_adapter_then_unload','clean_base_then_saved_adapter'):
        if route.startswith('historical'):
            fresh=train.model_new(torch,device);base=fresh.unload();del fresh
        else:
            base=AutoModelForSequenceClassification.from_pretrained(str(WORKSPACE/'.tmp/priority-model-experiment/pretrained'),
                local_files_only=True,token=False,use_safetensors=True,num_labels=3,id2label=dict(enumerate(core.NAMES)),
                label2id={name:i for i,name in enumerate(core.NAMES)},attn_implementation='sdpa').to(device)
        model=PeftModel.from_pretrained(base,str(checkpoint),local_files_only=True,is_trainable=False).to(device)
        model.eval()
        tensors=checks(model,saved,torch)
        status=model_status(model)
        with torch.inference_mode(),train.cast(torch,device):logits=model(**inputs).logits.float().cpu()
        probs=logits.softmax(-1)
        assert torch.isfinite(probs).all() and torch.allclose(probs.sum(-1),torch.ones(3),atol=1e-6)
        results[route]={'tensor_checks':tensors,'exact_matches':sum(r['exact_match'] for r in tensors),
            'tensor_count':len(tensors),'status':status,'sentinel_logits':logits.tolist(),
            'sentinel_probabilities':probs.tolist(),'sentinel_argmax_labels':[core.NAMES[i] for i in probs.argmax(-1).tolist()]}
        core.write_json(OUT/(route+'.json'),results[route],exclusive=True)
        print(json.dumps({'route':route,'exact_tensors':results[route]['exact_matches'],'total':len(tensors),
            'disabled_LoRA_layers':sum(bool(r['disable_adapters']) for r in status['layers'])}),flush=True)
        del model,base;gc.collect()
        if device.type=='cuda':torch.cuda.empty_cache()
    difference=max(abs(a-b) for x,y in zip(results['historical_fresh_adapter_then_unload']['sentinel_logits'],results['clean_base_then_saved_adapter']['sentinel_logits']) for a,b in zip(x,y))
    for name,sha in {**snapshot,**historical}.items():assert core.sha_file(WORKSPACE/name)==sha,name
    report={'checkpoint':str(checkpoint),'checkpoint_sha256':selected['checkpoint_hashes']['adapter_model.safetensors'],
        'pretrained_model':core.MODEL_ID,'revision':core.REVISION,'pretrained_and_FT1_hash_checks_passed':True,
        'sentinels_are_fictional_unlabeled_implementation_tests_not_evaluation':True,'sentinel_strings':sentinels,
        'tokenizer_checkpoint_base_sentinel_ids_match':True,'max_sentinel_logit_difference_between_loaders':difference,
        'historical_exact_saved_tensors':results['historical_fresh_adapter_then_unload']['exact_matches'],
        'clean_exact_saved_tensors':results['clean_base_then_saved_adapter']['exact_matches'],
        'saved_tensor_count':len(saved),'existing_artifacts_unchanged':True,'DEV60_inference_performed':False,
        'retraining_performed':False}
    core.write_json(OUT/'loading-audit.json',report,exclusive=True)
    print(json.dumps(report,indent=2))


if __name__=='__main__':main()
