import {onMounted,onUnmounted} from 'vue';
export function useEmployeeApp(){
 onMounted(()=>{window.employeePortalHead?.(true);navigator.serviceWorker?.register('/employee-sw.js',{scope:'/employee-portal/',updateViaCache:'none'}).catch(()=>{});});
 onUnmounted(()=>window.employeePortalHead?.(false));
}
