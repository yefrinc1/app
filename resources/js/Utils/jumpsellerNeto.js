export const esPedidoJumpseller = (pedido) =>
    String(pedido?.canal_venta || '').toLowerCase() === 'jumpseller'
    || Boolean(pedido?.jumpseller_order_id);

export const esPagoJumpseller = (pago, pedido) =>
    String(pago?.metodo_pago || '').toLowerCase() === 'jumpseller'
    || esPedidoJumpseller(pedido);

export const pagoJumpsellerSinNeto = (pago, pedido) =>
    pago?.estado === 'aprobado'
    && esPagoJumpseller(pago, pedido)
    && !(pago?.liquidaciones || []).length;
