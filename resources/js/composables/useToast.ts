import { toast, type ExternalToast } from 'vue-sonner';

export type ToastOptions = ExternalToast;

export interface ToastApi {
    success: (message: string, options?: ToastOptions) => string | number;
    error: (message: string, options?: ToastOptions) => string | number;
    warning: (message: string, options?: ToastOptions) => string | number;
    info: (message: string, options?: ToastOptions) => string | number;
    message: (message: string, options?: ToastOptions) => string | number;
    loading: (message: string, options?: ToastOptions) => string | number;
    promise: typeof toast.promise;
    dismiss: (id?: string | number) => void;
}

/** Thin wrapper over vue-sonner so pages never import the toast library directly. */
export const toastApi: ToastApi = {
    success: (message, options) => toast.success(message, options),
    error: (message, options) => toast.error(message, options),
    warning: (message, options) => toast.warning(message, options),
    info: (message, options) => toast.info(message, options),
    message: (message, options) => toast(message, options),
    loading: (message, options) => toast.loading(message, options),
    promise: (...args) => toast.promise(...args),
    dismiss: (id) => {
        toast.dismiss(id);
    },
};

export function useToast(): ToastApi {
    return toastApi;
}
