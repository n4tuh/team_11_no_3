import { reactive } from 'vue'

export const session = reactive({
  user: null,
  loaded: false,
  // Đổi số này khi đăng nhập/đăng xuất để bỏ qua phản hồi của phiên cũ.
  version: 0,
})
