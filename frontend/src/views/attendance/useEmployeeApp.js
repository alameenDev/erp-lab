import {onMounted} from 'vue';
export function useEmployeeApp(){
 onMounted(()=>{navigator.serviceWorker?.register('/employee-sw.js',{scope:'/employee-portal/',updateViaCache:'none'}).catch(()=>{});});
}
