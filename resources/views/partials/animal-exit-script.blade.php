@push('scripts')
<script>
function animalExitDialog(cooperatives, labels, natureOptions, baseUrl, optionsUrl, today, monitoringMode = false) {
    const fields=Object.keys(labels);
    return {cooperatives, farmers:[], animals:[], labels, fields, mode:'add', record:{}, draft:{}, natureOptions, error:'', query:'', saving:false,
        loadingFarmers:false, loadingAnimals:false, monitoringContext:null,
        titles:{add:'Add Exit',view:'Exit Record Details',edit:'Edit Exit Record',delete:'Delete exit record?',monitoring:'Add Exit'},
        get entryMode() { return ['add', 'edit', 'monitoring'].includes(this.mode); },
        options(picker){
            if(picker==='cooperative')return cooperatives.map(item=>({id:item.id,name:item.cooperative_name}));
            if(picker==='farmer')return this.farmers;
            return this.animals.map(item=>({id:item.id,name:item.animal_name ? item.animal_number+' — '+item.animal_name : item.animal_number}));
        },
        pickerDisabled(picker){
            return (picker==='farmer' && (!this.cooperative || this.loadingFarmers))
                || (picker==='animal' && (!this.farmer || this.loadingAnimals));
        },
        pickerValue(picker){
            const selected=this.options(picker).find(item=>String(item.id)===this[picker]);
            if(selected)return selected.name;
            if(picker==='cooperative')return 'Select cooperative';
            if(picker==='farmer')return this.cooperative ? (this.loadingFarmers ? 'Loading farmers…' : 'Select farmer') : 'Select a cooperative first';
            return this.farmer ? (this.loadingAnimals ? 'Loading animals…' : 'Select animal') : 'Select a farmer first';
        },
        togglePicker(picker,wrapper){
            this.openPicker=this.openPicker===picker ? '' : picker;
            this.query='';
            if(this.openPicker)this.$nextTick(()=>wrapper.querySelector('input[type="search"]').focus());
        },
        async choose(picker,item,wrapper){
            const id=String(item.id);
            const changed=this[picker]!==id;
            this[picker]=id;
            if(changed && picker==='cooperative'){
                this.farmer=this.animal=''; this.farmers=[]; this.animals=[];
                this.draft.entrustment=this.draft.ownership_status='';
                this.openPicker='';
                await this.loadFarmers(id);
            }else if(changed && picker==='farmer'){
                this.animal=''; this.animals=[];
                this.draft.entrustment=this.draft.ownership_status='';
                this.openPicker='';
                await this.loadAnimals(id);
            }else{
                this.openPicker='';
                wrapper.querySelector('button').focus();
            }
        },
        selectAnimal(id){
            const selected=this.animals.find(item=>String(item.id)===id);
            this.animal=id;
            this.draft.entrustment=selected?.entrustment || '';
            this.draft.ownership_status=selected?.ownership_status || '';
        },
        async loadFarmers(cooperativeId){
            this.loadingFarmers=true; this.error='';
            try{
                const url=new URL(optionsUrl,window.location.origin); url.searchParams.set('cooperative_id',cooperativeId);
                const response=await fetch(url,{headers:{Accept:'application/json'}});
                if(!response.ok)throw new Error('Could not load farmers for this cooperative.');
                const data=await response.json();
                if(this.cooperative===cooperativeId)this.farmers=data.farmers||[];
            }catch(error){if(this.cooperative===cooperativeId)this.error=error.message;}
            finally{if(this.cooperative===cooperativeId)this.loadingFarmers=false;}
        },
        async loadAnimals(farmerId){
            this.loadingAnimals=true; this.error='';
            try{
                const url=new URL(optionsUrl,window.location.origin); url.searchParams.set('farmer_id',farmerId);
                const response=await fetch(url,{headers:{Accept:'application/json'}});
                if(!response.ok)throw new Error('Could not load animals for this farmer.');
                const data=await response.json();
                if(this.farmer===farmerId)this.animals=data.animals||[];
            }catch(error){if(this.farmer===farmerId)this.error=error.message;}
            finally{if(this.farmer===farmerId)this.loadingAnimals=false;}
        },
        showExit({mode,record={}}){
            if(this.saving)return;
            this.mode=mode;
            this.record=record;
            this.error='';
            this.cooperative=this.farmer=this.animal=this.openPicker='';
            this.farmers=[]; this.animals=[]; this.loadingFarmers=this.loadingAnimals=false;
            this.draft=Object.fromEntries(fields.map(field=>[field,record[field] ?? (mode==='add' && field==='exit_date' ? today : '')]));
            this.natureOptions=[...new Set([...natureOptions,...(record.nature_of_exit ? [record.nature_of_exit] : [])])];
            this.$root.showModal();
            this.$nextTick(()=>this.$refs.cancel.focus());
        },
        showMonitoringExit(context) {
            if (!monitoringMode) return;
            this.monitoringContext = context;
            this.showExit({mode: 'monitoring', record: {
                exit_date: context.reportDate || today,
                entrustment: context.dam.entrustment,
                ownership_status: context.dam.ownership_status,
                ...context.data,
                cooperative_name: context.cooperative,
                farmer_name: context.farmer,
                animal_identifier: context.registryId,
            }});
        },
        finishMonitoringExit(data) {
            const index = this.monitoringContext.index;
            this.$root.close();
            this.$dispatch('monitoring-exit-draft', {index, data});
        },
        async save(){
            if (this.mode === 'monitoring') {
                this.finishMonitoringExit({...this.draft});
                return;
            }
            if(this.saving || this.mode==='view' || (this.mode==='add' ? !this.animal : !this.record.record_id))return;
            const adding=this.mode==='add';
            const deleting=this.mode==='delete';
            const payload=adding ? {...this.draft,cooperative_id:this.cooperative,farmer_id:this.farmer,carabao_id:this.animal} : this.draft;
            this.saving=true;
            this.error='';
            try{
                const response=await fetch(adding ? baseUrl : baseUrl+'/'+this.record.record_id,{
                    method:adding ? 'POST' : (deleting ? 'DELETE' : 'PUT'),
                    headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]')?.content || ''},
                    body:deleting ? undefined : JSON.stringify(payload)
                });
                if(!response.ok){
                    const result=await response.json().catch(()=>({}));
                    throw Error(Object.values(result.errors || {}).flat()[0] || result.message || 'Could not save the exit record.');
                }
                this.$root.close();
                if(adding)window.location.assign(baseUrl);
                else window.location.reload();
            }catch(error){
                this.error=error.message;
            }finally{
                this.saving=false;
            }
        }
    };
}
</script>
@endpush
