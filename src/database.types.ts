export type Database = {
  public: {
    Tables: {
      profiles: {
        Row: {
          id: string;
          role: 'admin' | 'customer';
          display_name: string;
          customer_id: number | null;
          created_at: string;
        };
        Insert: {
          id: string;
          role?: 'admin' | 'customer';
          display_name?: string;
          customer_id?: number | null;
          created_at?: string;
        };
        Update: {
          id?: string;
          role?: 'admin' | 'customer';
          display_name?: string;
          customer_id?: number | null;
          created_at?: string;
        };
        Relationships: [];
      };
      products: {
        Row: {
          id: number;
          name: string;
          description: string;
          price: number;
          unit: string;
          category: string;
          stock: number;
          created_at: string;
          is_active: boolean;
          low_stock_threshold: number;
          low_stock_notified: boolean;
        };
        Insert: {
          id?: number;
          name: string;
          description?: string;
          price: number;
          unit?: string;
          category?: string;
          stock?: number;
          created_at?: string;
          is_active?: boolean;
          low_stock_threshold?: number;
          low_stock_notified?: boolean;
        };
        Update: {
          id?: number;
          name?: string;
          description?: string;
          price?: number;
          unit?: string;
          category?: string;
          stock?: number;
          created_at?: string;
          is_active?: boolean;
          low_stock_threshold?: number;
          low_stock_notified?: boolean;
        };
        Relationships: [];
      };
    };
    Views: Record<string, never>;
    Functions: {
      app_health: {
        Args: Record<string, never>;
        Returns: boolean;
      };
      is_admin: {
        Args: Record<string, never>;
        Returns: boolean;
      };
    };
    Enums: Record<string, never>;
    CompositeTypes: Record<string, never>;
  };
};
