<?php

namespace App\Support;

/** Every fixed list of choices in the application, as value => label. */
class Options
{
    public const LISTING_TYPES = ['sale' => 'Sale', 'rent' => 'Rent', 'lease' => 'Lease'];

    public const SEGMENTS = ['residential' => 'Residential', 'commercial' => 'Commercial', 'land' => 'Land and plots'];

    public const PROPERTY_STATUSES = [
        'draft' => 'Draft', 'pending' => 'Pending approval', 'available' => 'Available', 'negotiation' => 'Under negotiation',
        'booked' => 'Booked', 'sold' => 'Sold', 'rented' => 'Rented', 'expired' => 'Expired', 'inactive' => 'Inactive',
    ];

    public const PUBLIC_STATUSES = ['available', 'negotiation', 'booked'];

    public const FURNISHING = ['unfurnished' => 'Unfurnished', 'semi' => 'Semi-furnished', 'full' => 'Fully furnished'];

    public const CONSTRUCTION = ['ready' => 'Completed', 'under_construction' => 'Under construction', 'new_launch' => 'New launch'];

    public const POSSESSION = ['immediate' => 'Immediate', '3_months' => 'Within 3 months', '6_months' => 'Within 6 months', '1_year' => 'Within 1 year', 'later' => 'After 1 year'];

    public const FACING = ['north' => 'North', 'south' => 'South', 'east' => 'East', 'west' => 'West', 'north_east' => 'North-east', 'north_west' => 'North-west', 'south_east' => 'South-east', 'south_west' => 'South-west'];

    public const AMENITIES = ['Lift', 'Power backup', 'Security', 'CCTV', 'Gymnasium', 'Swimming pool', 'Clubhouse', 'Garden', 'Play area', 'Water supply', 'Gas pipeline', 'Wi-Fi', 'Air conditioning', 'Modular kitchen', 'Visitor parking', 'Fire safety', 'Servant room', 'Pet friendly'];

    public const CUSTOMER_TYPES = ['buyer' => 'Buyer', 'seller' => 'Seller', 'owner' => 'Property owner', 'tenant' => 'Tenant', 'investor' => 'Investor', 'builder' => 'Builder', 'agent' => 'Agent'];

    public const REQUIREMENTS = ['buy' => 'Buy', 'rent' => 'Rent', 'lease' => 'Lease', 'sell' => 'Sell or let out'];

    public const LEAD_SOURCES = ['website' => 'Website', 'whatsapp' => 'WhatsApp', 'phone' => 'Phone call', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'google_ads' => 'Google Ads', 'portal' => 'Property portal', 'walk_in' => 'Walk-in', 'referral' => 'Referral', 'manual' => 'Manual entry'];

    public const FOLLOW_UP_TYPES = ['call' => 'Phone call', 'whatsapp' => 'WhatsApp', 'meeting' => 'Meeting', 'email' => 'Email', 'visit' => 'Visit'];

    public const VISIT_STATUSES = ['scheduled' => 'Scheduled', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'rescheduled' => 'Rescheduled', 'cancelled' => 'Cancelled', 'unavailable' => 'Customer unavailable'];

    public const VISIT_OPEN = ['scheduled', 'confirmed', 'rescheduled'];

    public const VISIT_TYPES = ['physical' => 'Physical', 'virtual' => 'Virtual'];

    public const VISIT_SLOTS = ['10:00' => '10:00 AM', '11:00' => '11:00 AM', '12:00' => '12:00 PM', '13:00' => '1:00 PM', '14:00' => '2:00 PM', '15:00' => '3:00 PM', '16:00' => '4:00 PM', '17:00' => '5:00 PM', '18:00' => '6:00 PM'];

    public const DEAL_TYPES = ['sale' => 'Sale', 'rent' => 'Rental'];

    public const DEAL_STAGES = ['negotiation' => 'Negotiation', 'token_received' => 'Token received', 'agreement_pending' => 'Agreement pending', 'agreement_completed' => 'Agreement completed', 'registration' => 'Registration or handover', 'closed' => 'Closed', 'lost' => 'Lost'];

    public const DEAL_APPROVALS = ['draft' => 'Draft', 'pending' => 'Awaiting approval', 'confirmed' => 'Confirmed', 'rejected' => 'Sent back', 'cancelled' => 'Cancelled'];

    public const SALE_BROKERAGE = ['percent' => 'Percentage', 'fixed' => 'Fixed amount', 'custom' => 'Custom amount', 'waived' => 'Waived'];

    public const RENT_BROKERAGE = ['days15' => "15 days' rent", 'month1' => "One month's rent", 'month2' => "Two months' rent", 'months' => 'Custom number of months', 'fixed' => 'Fixed amount', 'waived' => 'Waived'];

    public const DURATIONS = [6, 11, 12, 24, 36];

    public const COMMISSION_TYPES = ['percent' => 'Percentage of brokerage', 'fixed' => 'Fixed amount per deal', 'custom' => 'Custom (fixed amount plus percentage)'];

    public const FEE_TYPES = ['percent' => 'Percentage of rent', 'fixed' => 'Fixed amount per month'];

    public const TENANCY_STATUSES = ['active' => 'Active', 'expiring' => 'Expiring soon', 'expired' => 'Expired', 'renewed' => 'Renewed', 'vacated' => 'Vacated', 'cancelled' => 'Cancelled'];

    public const CHECK_STATUSES = ['pending' => 'Pending', 'submitted' => 'Submitted', 'verified' => 'Verified', 'rejected' => 'Rejected'];

    public const PAYMENT_METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'bank' => 'Bank transfer', 'cheque' => 'Cheque', 'other' => 'Other'];

    public const RENT_STATUSES = ['pending' => 'Pending', 'partial' => 'Partially paid', 'paid' => 'Paid', 'overdue' => 'Overdue', 'advance' => 'Advance received', 'prior' => 'Paid earlier', 'cancelled' => 'Cancelled'];

    public const BROKERAGE_STATUSES = ['pending' => 'Pending', 'partial' => 'Partially received', 'paid' => 'Received', 'waived' => 'Waived', 'cancelled' => 'Cancelled'];

    public const REMINDER_DAYS = [0 => 'On the due date', 1 => 'One day before', 2 => 'Two days before', 3 => 'Three days before', 5 => 'Five days before', 7 => 'Seven days before'];

    public const ASSIGNMENT = ['manual' => 'Manual only', 'round_robin' => 'Round-robin', 'availability' => 'Fewest open leads', 'locality' => 'By locality', 'category' => 'By property category'];

    public const VERIFICATION = ['ownership' => 'Ownership verified', 'documents' => 'Documents checked', 'location' => 'Location confirmed', 'pricing' => 'Price reviewed', 'photos' => 'Photos and videos reviewed'];

    public const DOCUMENT_KINDS = ['ownership' => 'Ownership document', 'agreement' => 'Agreement', 'kyc' => 'KYC document', 'police' => 'Police verification', 'registry' => 'Registry', 'receipt' => 'Receipt', 'other' => 'Other'];

    public const COLORS = [
        'draft' => 'slate', 'pending' => 'amber', 'available' => 'emerald', 'negotiation' => 'violet', 'booked' => 'sky', 'sold' => 'teal', 'rented' => 'teal', 'expired' => 'red', 'inactive' => 'slate',
        'scheduled' => 'sky', 'confirmed' => 'emerald', 'completed' => 'emerald', 'rescheduled' => 'amber', 'cancelled' => 'slate', 'unavailable' => 'red',
        'token_received' => 'sky', 'agreement_pending' => 'amber', 'agreement_completed' => 'teal', 'registration' => 'teal', 'closed' => 'emerald', 'lost' => 'red', 'rejected' => 'red',
        'active' => 'emerald', 'expiring' => 'amber', 'renewed' => 'sky', 'vacated' => 'slate',
        'partial' => 'amber', 'paid' => 'emerald', 'overdue' => 'red', 'advance' => 'sky', 'prior' => 'slate', 'waived' => 'slate',
        'submitted' => 'sky', 'verified' => 'emerald', 'changes_requested' => 'amber', 'approved' => 'emerald',
        'liked' => 'emerald', 'shared' => 'sky', 'shortlisted' => 'violet',
    ];

    public static function months(int $months): string
    {
        return $months.' month'.($months === 1 ? '' : 's');
    }
}
