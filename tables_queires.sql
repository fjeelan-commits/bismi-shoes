//login master
 create table login_master (
    id int PRIMARY KEY AUTO_INCREMENT,
    user_id varchar(11),
    user_name varchar(30),
    user_password varchar(10),
    crt_date date NULL DEFAULT CURRENT_TIMESTAMP
);


insert

insert into
    login_master (user_id, user_name, user_password)
values
    ("AH", "Althaf", "123");

// company master

create table company_master (
    id int PRIMARY KEY AUTO_INCREMENT,
    company_name varchar(50),
    short_name varchar(15),
    address1 varchar(30),
    address2 varchar(30),
    address3 varchar(30),
    city varchar(20),
    state varchar(30),
    pincode int (6),
    contact varchar(25),
    email varchar(50),
    gst varchar(15),
    bank_name varchar(50),
    bank_account bigint (16),
    bank_ifsc varchar(10),
    crt_date date NULL DEFAULT CURRENT_TIMESTAMP
);

insert into
    company_master (
        company_name,
        short_name,
        address1,
        address2,
        address3,
        city,
        state,
        pincode,
        contact,
        email,
        gst,
        bank_name,
        bank_account,
        bank_ifsc
    )
values
    (
        "BISMI SHOES.",
        "Bismi",
        "No. 33, 3rd Street",
        "Teachers Colony",
        "Kodungaiyur",
        "Chennai",
        "Tamil Nadu",
        600118,
        "9176761592",
        "bismishoes4157@gmail.com",
        "33DTKPS4157N1ZZ",
        "Kotak Bank LTD.",
        12345678,
        "KBL1234"
    );

-- supplier master
create table supplier_master (
    supp_id int PRIMARY KEY AUTO_INCREMENT,
    supplier_name varchar(50) NOT NULL,
    address1 varchar(30),
    address2 varchar(30),
    address3 varchar(30),
    city varchar(20),
    state varchar(30),
    pincode varchar(6),
    contact varchar(25),
    email varchar(50),
    gst varchar(15),
    bank_name varchar(50),
    bank_account varchar(20),
    bank_ifsc varchar(15),
    crt_date date NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (supplier_name)
);



INSERT INTO supplier_master
(
    supplier_name,
    address1,
    address2,
    address3,
    city,
    state,
    pincode,
    contact,
    email,
    gst,
    bank_name,
    bank_account,
    bank_ifsc
)
VALUES
('ABC Footwear Distributors', 'No 12, Main Road', 'T Nagar', 'Near Bus Stand', 'Chennai', 'Tamil Nadu', '600017', '9876500001', 'abc@example.com', '33ABCDE1234F1Z5', 'HDFC Bank', '50100012345678', 'HDFC0001234'),

('Classic Shoe Traders', 'No 25, NSC Bose Road', 'Parrys', 'Near Market', 'Chennai', 'Tamil Nadu', '600001', '9876500002', 'classic@example.com', '33ABCDE1235F1Z5', 'ICICI Bank', '123456789012', 'ICIC0001234'),

('Metro Footwear Agency', 'No 45, Ranganathan Street', 'T Nagar', 'Near Railway Station', 'Chennai', 'Tamil Nadu', '600017', '9876500003', 'metro@example.com', '33ABCDE1236F1Z5', 'SBI', '123456789013', 'SBIN0001234'),

('Royal Shoe Company', 'No 18, Bazaar Street', 'Sowcarpet', 'Near Temple', 'Chennai', 'Tamil Nadu', '600079', '9876500004', 'royal@example.com', '33ABCDE1237F1Z5', 'Axis Bank', '123456789014', 'UTIB0001234'),

('Fashion Footwear Supply', 'No 32, Anna Salai', 'Mount Road', 'Near LIC', 'Chennai', 'Tamil Nadu', '600002', '9876500005', 'fashion@example.com', '33ABCDE1238F1Z5', 'HDFC Bank', '50100012345679', 'HDFC0001234'),

('Star Footwear Agencies', 'No 10, Big Street', 'Triplicane', 'Near Mosque', 'Chennai', 'Tamil Nadu', '600005', '9876500006', 'star@example.com', '33ABCDE1239F1Z5', 'Canara Bank', '123456789015', 'CNRB0001234'),

('New India Shoe Traders', 'No 56, Usman Road', 'T Nagar', 'Near Market', 'Chennai', 'Tamil Nadu', '600017', '9876500007', 'newindia@example.com', '33ABCDE1240F1Z5', 'Indian Bank', '123456789016', 'IDIB0001234'),

('Comfort Footwear', 'No 22, Arcot Road', 'Vadapalani', 'Near Metro', 'Chennai', 'Tamil Nadu', '600026', '9876500008', 'comfort@example.com', '33ABCDE1241F1Z5', 'Axis Bank', '123456789017', 'UTIB0001234'),

('Prime Shoe Distributors', 'No 15, 100 Feet Road', 'Ashok Nagar', 'Near Bus Stop', 'Chennai', 'Tamil Nadu', '600083', '9876500009', 'prime@example.com', '33ABCDE1242F1Z5', 'SBI', '123456789018', 'SBIN0001234'),

('Golden Footwear Traders', 'No 40, GST Road', 'Chromepet', 'Near Railway Station', 'Chennai', 'Tamil Nadu', '600044', '9876500010', 'golden@example.com', '33ABCDE1243F1Z5', 'HDFC Bank', '50100012345680', 'HDFC0001234'),

('Sri Murugan Footwear', 'No 21, Bazaar Road', 'Salem Town', 'Near Market', 'Salem', 'Tamil Nadu', '636001', '9876500011', 'murugan@example.com', '33ABCDE1244F1Z5', 'Indian Bank', '123456789019', 'IDIB0001234'),

('Kumar Shoe Agencies', 'No 33, Big Bazaar Street', 'Town Hall', 'Near Clock Tower', 'Coimbatore', 'Tamil Nadu', '641001', '9876500012', 'kumar@example.com', '33ABCDE1245F1Z5', 'SBI', '123456789020', 'SBIN0001234'),

('Classic Leather House', 'No 19, Main Bazaar', 'Vellore', 'Near Bus Stand', 'Vellore', 'Tamil Nadu', '632004', '9876500013', 'classic2@example.com', '33ABCDE1246F1Z5', 'Canara Bank', '123456789021', 'CNRB0001234'),

('Bharath Footwear Supply', 'No 28, Market Road', 'Erode', 'Near Railway Station', 'Erode', 'Tamil Nadu', '638001', '9876500014', 'bharath@example.com', '33ABCDE1247F1Z5', 'Axis Bank', '123456789022', 'UTIB0001234'),

('A1 Shoe Distributors', 'No 11, Car Street', 'Madurai', 'Near Temple', 'Madurai', 'Tamil Nadu', '625001', '9876500015', 'a1@example.com', '33ABCDE1248F1Z5', 'HDFC Bank', '50100012345681', 'HDFC0001234'),

('Best Footwear Traders', 'No 42, Main Road', 'Tiruppur', 'Near Bus Stand', 'Tiruppur', 'Tamil Nadu', '641601', '9876500016', 'best@example.com', '33ABCDE1249F1Z5', 'Indian Bank', '123456789023', 'IDIB0001234'),

('Sunrise Shoe Company', 'No 17, Market Street', 'Tirunelveli', 'Near Junction', 'Tirunelveli', 'Tamil Nadu', '627001', '9876500017', 'sunrise@example.com', '33ABCDE1250F1Z5', 'SBI', '123456789024', 'SBIN0001234'),

('Maharaja Footwear', 'No 29, Main Bazaar', 'Trichy', 'Near Market', 'Tiruchirappalli', 'Tamil Nadu', '620002', '9876500018', 'maharaja@example.com', '33ABCDE1251F1Z5', 'Canara Bank', '123456789025', 'CNRB0001234'),

('Excellent Shoe Traders', 'No 35, Gandhi Road', 'Kanchipuram', 'Near Bus Stand', 'Kanchipuram', 'Tamil Nadu', '631501', '9876500019', 'excellent@example.com', '33ABCDE1252F1Z5', 'Axis Bank', '123456789026', 'UTIB0001234'),

('Universal Footwear', 'No 14, Bazaar Street', 'Dindigul', 'Near Railway Station', 'Dindigul', 'Tamil Nadu', '624001', '9876500020', 'universal@example.com', '33ABCDE1253F1Z5', 'HDFC Bank', '50100012345682', 'HDFC0001234'),

('Max Shoe Distributors', 'No 55, Main Road', 'Bangalore', 'Near Commercial Street', 'Bengaluru', 'Karnataka', '560001', '9876500021', 'max@example.com', '29ABCDE1234F1Z5', 'SBI', '123456789027', 'SBIN0001234'),

('Classic Leather Traders', 'No 20, MG Road', 'Shivajinagar', 'Near Bus Stand', 'Bengaluru', 'Karnataka', '560001', '9876500022', 'leather@example.com', '29ABCDE1235F1Z5', 'HDFC Bank', '50100012345683', 'HDFC0001234'),

('Delhi Footwear Agency', 'No 15, Karol Bagh', 'Ajmal Khan Road', 'Near Market', 'New Delhi', 'Delhi', '110005', '9876500023', 'delhi@example.com', '07ABCDE1234F1Z5', 'ICICI Bank', '123456789028', 'ICIC0001234'),

('Mumbai Shoe Traders', 'No 30, Crawford Market', 'Fort', 'Near Station', 'Mumbai', 'Maharashtra', '400001', '9876500024', 'mumbai@example.com', '27ABCDE1234F1Z5', 'Axis Bank', '123456789029', 'UTIB0001234'),

('Hyderabad Footwear Supply', 'No 44, Abids Road', 'Abids', 'Near Market', 'Hyderabad', 'Telangana', '500001', '9876500025', 'hyderabad@example.com', '36ABCDE1234F1Z5', 'SBI', '123456789030', 'SBIN0001234'),

('Kolkata Shoe Agencies', 'No 18, Bentinck Street', 'Esplanade', 'Near Market', 'Kolkata', 'West Bengal', '700001', '9876500026', 'kolkata@example.com', '19ABCDE1234F1Z5', 'HDFC Bank', '50100012345684', 'HDFC0001234'),

('Pioneer Footwear', 'No 25, Market Road', 'Ernakulam', 'Near Bus Stand', 'Kochi', 'Kerala', '682011', '9876500027', 'pioneer@example.com', '32ABCDE1234F1Z5', 'Federal Bank', '123456789031', 'FDRL0001234'),

('Malabar Shoe Traders', 'No 12, Main Bazaar', 'Calicut', 'Near Railway Station', 'Kozhikode', 'Kerala', '673001', '9876500028', 'malabar@example.com', '32ABCDE1235F1Z5', 'South Indian Bank', '123456789032', 'SIBL0001234'),

('Vijay Footwear Distributors', 'No 35, Market Street', 'Vijayawada', 'Near Bus Stand', 'Vijayawada', 'Andhra Pradesh', '520001', '9876500029', 'vijay@example.com', '37ABCDE1234F1Z5', 'SBI', '123456789033', 'SBIN0001234'),

('National Shoe Company', 'No 21, Main Road', 'Pondicherry', 'Near Beach Road', 'Puducherry', 'Puducherry', '605001', '9876500030', 'national@example.com', '34ABCDE1234F1Z5', 'Indian Bank', '123456789034', 'IDIB0001234'),

('Elite Footwear Traders', 'No 16, Market Road', 'Ambattur', 'Near Bus Stand', 'Chennai', 'Tamil Nadu', '600053', '9876500031', 'elite@example.com', '33ABCDE1254F1Z5', 'HDFC Bank', '50100012345685', 'HDFC0001234'),

('Diamond Shoe Agencies', 'No 23, Arcot Road', 'Porur', 'Near Junction', 'Chennai', 'Tamil Nadu', '600116', '9876500032', 'diamond@example.com', '33ABCDE1255F1Z5', 'SBI', '123456789035', 'SBIN0001234'),

('Rainbow Footwear', 'No 38, Poonamallee Road', 'Egmore', 'Near Railway Station', 'Chennai', 'Tamil Nadu', '600008', '9876500033', 'rainbow@example.com', '33ABCDE1256F1Z5', 'Axis Bank', '123456789036', 'UTIB0001234'),

('Sakthi Shoe Traders', 'No 13, Market Street', 'Tambaram', 'Near Railway Station', 'Chennai', 'Tamil Nadu', '600045', '9876500034', 'sakthi@example.com', '33ABCDE1257F1Z5', 'Indian Bank', '123456789037', 'IDIB0001234'),

('M K Footwear Suppliers', 'No 27, Main Road', 'Avadi', 'Near Bus Stand', 'Chennai', 'Tamil Nadu', '600054', '9876500035', 'mk@example.com', '33ABCDE1258F1Z5', 'Canara Bank', '123456789038', 'CNRB0001234'),

('Sree Balaji Shoe Company', 'No 19, Bazaar Road', 'Guindy', 'Near Industrial Estate', 'Chennai', 'Tamil Nadu', '600032', '9876500036', 'balaji@example.com', '33ABCDE1259F1Z5', 'HDFC Bank', '50100012345686', 'HDFC0001234'),

('Comfort Zone Distributors', 'No 31, Main Street', 'Perambur', 'Near Railway Station', 'Chennai', 'Tamil Nadu', '600011', '9876500037', 'comfortzone@example.com', '33ABCDE1260F1Z5', 'SBI', '123456789039', 'SBIN0001234'),

('New Star Shoe Traders', 'No 42, Market Road', 'Royapettah', 'Near Hospital', 'Chennai', 'Tamil Nadu', '600014', '9876500038', 'newstar@example.com', '33ABCDE1261F1Z5', 'ICICI Bank', '123456789040', 'ICIC0001234'),

('Fashion World Footwear', 'No 24, Main Road', 'Mylapore', 'Near Temple', 'Chennai', 'Tamil Nadu', '600004', '9876500039', 'fashionworld@example.com', '33ABCDE1262F1Z5', 'Axis Bank', '123456789041', 'UTIB0001234'),

('Apex Shoe Distributors', 'No 17, Market Street', 'Nungambakkam', 'Near College', 'Chennai', 'Tamil Nadu', '600034', '9876500040', 'apex@example.com', '33ABCDE1263F1Z5', 'HDFC Bank', '50100012345687', 'HDFC0001234'),

('Trust Footwear Agency', 'No 29, Main Road', 'Kodambakkam', 'Near Railway Station', 'Chennai', 'Tamil Nadu', '600024', '9876500041', 'trust@example.com', '33ABCDE1264F1Z5', 'Indian Bank', '123456789042', 'IDIB0001234'),

('Global Shoe Traders', 'No 36, Market Road', 'Virugambakkam', 'Near Bus Stand', 'Chennai', 'Tamil Nadu', '600092', '9876500042', 'global@example.com', '33ABCDE1265F1Z5', 'Canara Bank', '123456789043', 'CNRB0001234'),

('Best Choice Footwear', 'No 11, Main Street', 'Valasaravakkam', 'Near Junction', 'Chennai', 'Tamil Nadu', '600087', '9876500043', 'bestchoice@example.com', '33ABCDE1266F1Z5', 'SBI', '123456789044', 'SBIN0001234'),

('City Shoe Distributors', 'No 40, Market Road', 'Thirumangalam', 'Near Metro Station', 'Chennai', 'Tamil Nadu', '600040', '9876500044', 'cityshoe@example.com', '33ABCDE1267F1Z5', 'Axis Bank', '123456789045', 'UTIB0001234'),

('Super Footwear Supply', 'No 22, Main Road', 'Mogappair', 'Near Bus Stand', 'Chennai', 'Tamil Nadu', '600037', '9876500045', 'super@example.com', '33ABCDE1268F1Z5', 'HDFC Bank', '50100012345688', 'HDFC0001234'),

('National Footwear Traders', 'No 15, Bazaar Street', 'Pallavaram', 'Near Market', 'Chennai', 'Tamil Nadu', '600043', '9876500046', 'national2@example.com', '33ABCDE1269F1Z5', 'SBI', '123456789046', 'SBIN0001234'),

('A1 Leather Products', 'No 33, Main Road', 'Ranipet', 'Near Bus Stand', 'Ranipet', 'Tamil Nadu', '632401', '9876500047', 'leatherproducts@example.com', '33ABCDE1270F1Z5', 'Indian Bank', '123456789047', 'IDIB0001234'),

('Premier Shoe Agencies', 'No 26, Market Road', 'Hosur', 'Near Bus Stand', 'Hosur', 'Tamil Nadu', '635109', '9876500048', 'premier@example.com', '33ABCDE1271F1Z5', 'Canara Bank', '123456789048', 'CNRB0001234'),

('Modern Footwear Company', 'No 18, Main Street', 'Karur', 'Near Market', 'Karur', 'Tamil Nadu', '639001', '9876500049', 'modern@example.com', '33ABCDE1272F1Z5', 'Axis Bank', '123456789049', 'UTIB0001234'),

('Supreme Shoe Distributors', 'No 39, Bazaar Road', 'Thanjavur', 'Near Bus Stand', 'Thanjavur', 'Tamil Nadu', '613001', '9876500050', 'supreme@example.com', '33ABCDE1273F1Z5', 'HDFC Bank', '50100012345689', 'HDFC0001234');
