// resources/js/lib/swal.js
import Swal from 'sweetalert2';

const swal = Swal.mixin({
  heightAuto: false,
  scrollbarPadding: false,
});

export default swal;
export { swal as Swal };