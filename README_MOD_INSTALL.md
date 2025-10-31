# AI Adaptive Quiz - Moodle Activity Module

This plugin has been converted from a block to an **activity module** that can be added to courses.

## 🚀 Quick Installation

1. **Copy the plugin folder** to your Moodle installation:
   ```
   Copy the entire 'aiquizgen' folder to: moodle/mod/aiquizgen/
   ```

2. **Run the installation script** (as admin):
   ```
   Visit: https://yourmoodle.com/mod/aiquizgen/install_mod.php
   ```

3. **Enable the module**:
   - Go to Site Administration → Plugins → Activity modules → Manage activities
   - Find "AI Adaptive Quiz" and ensure it's enabled

## 📝 Adding to Courses

1. Go to any course
2. Turn editing on
3. Click "Add an activity or resource"
4. Select "AI Adaptive Quiz" from the Activities section
5. Configure the quiz settings:
   - Name: Give your quiz a name
   - Number of Questions: 5, 10, 15, or 20
   - Difficulty: Adaptive (recommended) or fixed levels

## 🔧 Configuration

### API Key Setup
Create a `.env` file in your Moodle root directory:
```
OPENAI_API_KEY=your-openai-api-key-here
```

### Database Tables
The following tables will be created automatically:
- `aiquizgen` - Activity instances
- `aiq_question` - Generated questions
- `aiq_student` - Student ability tracking
- `aiq_log` - Quiz attempt logs
- `aiq_course_quiz` - Course quizzes
- `aiq_quiz_attempt` - Quiz attempts

## ✨ Features

- **Adaptive Questioning**: Uses IRT (Item Response Theory) to adjust difficulty
- **AI-Generated Questions**: Creates questions based on course content
- **Multiple Question Types**: Supports various cognitive levels (Bloom's Taxonomy)
- **Real-time Feedback**: Immediate explanations after each question
- **Progress Tracking**: Monitors student ability and performance
- **Course Integration**: Generates questions from actual course materials

## 🎯 Usage

1. **Students**: Click on the AI Adaptive Quiz activity in any course
2. **Select Questions**: Choose how many questions to generate (5-20)
3. **Take Quiz**: Answer questions that adapt to your ability level
4. **View Results**: See detailed feedback and explanations
5. **Track Progress**: Monitor improvement over time

## 🔍 Troubleshooting

### 404 Error Fix
If you get a 404 error, ensure:
- Plugin is in the correct location: `moodle/mod/aiquizgen/`
- Database tables are created (run install_mod.php)
- Module is enabled in admin settings

### No Questions Generated
- Check that OpenAI API key is configured in `.env` file
- Verify course has content (sections, activities, resources)
- Fallback questions will be used if AI generation fails

### Permission Issues
- Ensure proper file permissions: `chmod 755 moodle/mod/aiquizgen/`
- Check that web server can read the files

## 📊 Admin Features

- **Analytics Dashboard**: View student performance across courses
- **Question Management**: Monitor generated questions and usage
- **Performance Metrics**: Track system usage and effectiveness

## 🔒 Security Notes

- API keys are stored securely in `.env` file (not in database)
- Student data is anonymized in analytics
- Questions are generated dynamically to prevent cheating
- All database operations use Moodle's built-in security functions

## 📞 Support

If you encounter issues:
1. Check the Moodle error logs
2. Verify all files are in the correct location
3. Ensure database tables were created successfully
4. Test with a simple course first

The system will fall back to pre-seeded questions if AI generation fails, ensuring the quiz always works.