export interface CustomerMetric {
  customerId: string;
  customerName: string;
  amount: string;
}

export interface ProductMetric {
  productId: string;
  productName: string;
  amount: string;
}

export interface ScalarMetrics {
  purchasesCount: number;
  totalNetAmount: string;
  averageNetAmount: string;
  totalDiscountAmount: string;
  averageDiscountAmount: string;
  totalProductsAmount: string;
  averageProductUnitPrice: string;
}

export interface ByCustomerMetrics {
  totalNetAmountByCustomer: CustomerMetric[];
  averageNetAmountByCustomer: CustomerMetric[];
}

export interface ByProductMetrics {
  totalProductsAmountByProduct: ProductMetric[];
  averageProductsAmountByProduct: ProductMetric[];
}

export interface PurchaseItem {
  productName: string;
  quantity: number;
  unitPrice: string;
  lineTotal: string;
}

export interface Purchase {
  referenceCode: string;
  purchasedAt: string;
  grossAmount: string;
  discountAmount: string;
  netAmount: string;
  notes: string | null;
  customer: {
    name: string;
    email: string;
    document: string | null;
  };
  items: PurchaseItem[];
}

export interface PurchaseListResponse {
  items: Purchase[];
  total: number;
  limit: number;
  offset: number;
}

export interface ApiErrorEnvelope {
  error: string;
  message: string;
  details?: Record<string, string>;
}
